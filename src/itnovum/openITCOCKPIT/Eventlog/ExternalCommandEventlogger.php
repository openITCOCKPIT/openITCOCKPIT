<?php
// Copyright (C) 2015-2025  it-novum GmbH
// Copyright (C) 2025-today AVENDIS GmbH
//
// This file is dual licensed
//
// 1.
//     This program is free software: you can redistribute it and/or modify
//     it under the terms of the GNU General Public License as published by
//     the Free Software Foundation, version 3 of the License.
//
//     This program is distributed in the hope that it will be useful,
//     but WITHOUT ANY WARRANTY; without even the implied warranty of
//     MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
//     GNU General Public License for more details.
//
//     You should have received a copy of the GNU General Public License
//     along with this program.  If not, see <http://www.gnu.org/licenses/>.
//
// 2.
//     If you purchased an openITCOCKPIT Enterprise Edition you can use this file
//     under the terms of the openITCOCKPIT Enterprise Edition license agreement.
//     License agreement and license key will be shipped with the order
//     confirmation.

declare(strict_types=1);

namespace App\itnovum\openITCOCKPIT\Eventlog;

use App\Model\Entity\Host;
use App\Model\Table\EventlogsTable;
use App\Model\Table\HostsTable;
use App\Model\Table\ServicesTable;
use Authentication\Identity;
use Authentication\IdentityInterface;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use itnovum\openITCOCKPIT\Core\DbBackend;
use itnovum\openITCOCKPIT\Core\Views\Downtime;

/**
 * ITC-3897
 * Writes user executed external commands into the event log.
 *
 * The user is always the authenticated user. The free text "author" field of an external command
 * is only stored for information as data.author_input.
 *
 * Logging must never prevent the execution of a command. Exceptions are caught and logged by
 * ExternalCommands::eventlog(), which is the only caller of this class.
 */
class ExternalCommandEventlogger {

    /**
     * Downtime types as used by ExternalCommands::setHostDowntime()
     */
    private const HOST_DOWNTIME_COMMANDS = [
        0 => 'SCHEDULE_HOST_DOWNTIME',
        1 => 'SCHEDULE_HOST_DOWNTIME', // plus SCHEDULE_HOST_SVC_DOWNTIME for the services, see include_services
        2 => 'SCHEDULE_AND_PROPAGATE_TRIGGERED_HOST_DOWNTIME',
        3 => 'SCHEDULE_AND_PROPAGATE_HOST_DOWNTIME',
    ];

    private ?int $userId;

    /**
     * @param IdentityInterface $identity The authenticated user
     */
    public function __construct(IdentityInterface $identity) {
        $this->userId = $identity->get('id') !== null ? (int)$identity->get('id') : null;
    }

    /**
     * Used by ExternalCommands, which only knows the user id.
     *
     * @param int $userId
     * @return self
     */
    public static function forUserId(int $userId): self {
        return new self(new Identity(['id' => $userId]));
    }

    /**
     * Logs a raw Naemon command of NagiosModule/CmdController::submit() (API).
     * Must be called before the command is sent, because the acknowledgement or downtime to delete
     * is read from the current status.
     * Instance wide commands (e.g. ENABLE/DISABLE_NOTIFICATIONS) are logged with model System in the root container.
     * Commands without an event type are ignored.
     *
     * Commands for the services of a host only (SCHEDULE_HOST_SVC_DOWNTIME, ENABLE/DISABLE_HOST_SVC_NOTIFICATIONS,
     * SCHEDULE_FORCED_HOST_SVC_CHECKS) are logged as host event with include_services = true and the raw command
     * in data.command.
     *
     * @param string $command Naemon command, e.g. SCHEDULE_HOST_DOWNTIME
     * @param array $args Parameters of the command (host and service names already resolved to UUIDs)
     * @return bool
     */
    public function logSubmitCommand(string $command, array $args): bool {
        $hostUuid = (string)($args['hostUuid'] ?? '');
        $serviceUuid = (string)($args['serviceUuid'] ?? '');

        switch ($command) {
            case 'ACKNOWLEDGE_HOST_PROBLEM':
                return $this->logHostAckCreate(
                    $hostUuid,
                    'hostOnly',
                    (string)($args['comment'] ?? ''),
                    (string)($args['author'] ?? ''),
                    (int)($args['sticky'] ?? 0) === 2, // Naemon: 2 = sticky
                    (int)($args['notify'] ?? 1) > 0
                );

            case 'ACKNOWLEDGE_SVC_PROBLEM':
                return $this->logServiceAckCreate(
                    $hostUuid,
                    $serviceUuid,
                    (string)($args['comment'] ?? ''),
                    (string)($args['author'] ?? ''),
                    (int)($args['sticky'] ?? 0) === 2, // Naemon: 2 = sticky
                    (int)($args['notify'] ?? 1) > 0
                );

            case 'REMOVE_HOST_ACKNOWLEDGEMENT':
                $acknowledgement = [];
                $AcknowledgementHost = (new DbBackend())->getAcknowledgementHostsTable()->byHostUuid($hostUuid);
                if (!empty($AcknowledgementHost)) {
                    $acknowledgement = $AcknowledgementHost->toArray();
                }
                return $this->logHostAckDelete($hostUuid, $acknowledgement);

            case 'REMOVE_SVC_ACKNOWLEDGEMENT':
                $acknowledgement = [];
                $AcknowledgementService = (new DbBackend())->getAcknowledgementServicesTable()->byServiceUuid($serviceUuid);
                if (!empty($AcknowledgementService)) {
                    $acknowledgement = $AcknowledgementService->toArray();
                }
                return $this->logServiceAckDelete($hostUuid, $serviceUuid, $acknowledgement);

            case 'SCHEDULE_HOST_DOWNTIME':
            case 'SCHEDULE_HOST_SVC_DOWNTIME':
            case 'SCHEDULE_AND_PROPAGATE_TRIGGERED_HOST_DOWNTIME':
            case 'SCHEDULE_AND_PROPAGATE_HOST_DOWNTIME':
                $downtimetypes = [
                    'SCHEDULE_HOST_DOWNTIME'                         => 0,
                    'SCHEDULE_HOST_SVC_DOWNTIME'                     => 1,
                    'SCHEDULE_AND_PROPAGATE_TRIGGERED_HOST_DOWNTIME' => 2,
                    'SCHEDULE_AND_PROPAGATE_HOST_DOWNTIME'           => 3,
                ];
                return $this->logHostDowntimeCreate(
                    $hostUuid,
                    (int)($args['start_time'] ?? 0),
                    (int)($args['end_time'] ?? 0),
                    $downtimetypes[$command],
                    (string)($args['comment'] ?? ''),
                    (string)($args['author'] ?? ''),
                    $command
                );

            case 'SCHEDULE_SVC_DOWNTIME':
                return $this->logServiceDowntimeCreate(
                    $hostUuid,
                    $serviceUuid,
                    (int)($args['start_time'] ?? 0),
                    (int)($args['end_time'] ?? 0),
                    (string)($args['comment'] ?? ''),
                    (string)($args['author'] ?? '')
                );

            case 'DEL_HOST_DOWNTIME':
                // Only the internal downtime id is passed, the host is taken from the downtime history
                $DbBackend = new DbBackend();
                $downtime = $DbBackend->getDowntimehistoryHostsTable()->getHostUuidWithDowntimeByInternalDowntimeId($args['downtime_id'] ?? 0);
                if (empty($downtime)) {
                    return false;
                }
                $Downtime = new Downtime($downtime['DowntimeHosts']);
                $includeServices = (int)($args['include_services'] ?? 1) === 1;
                $deletedServiceDowntimes = 0;
                if ($includeServices) {
                    /** @var HostsTable $HostsTable */
                    $HostsTable = TableRegistry::getTableLocator()->get('Hosts');
                    $host = $HostsTable->getHostByUuid($downtime['Hosts']['uuid']);
                    $deletedServiceDowntimes = count($DbBackend->getDowntimehistoryServicesTable()->getServiceDowntimesByHostAndDowntime(
                        $host->get('id'),
                        $Downtime
                    ));
                }
                return $this->logHostDowntimeDelete(
                    (string)$downtime['Hosts']['uuid'],
                    $Downtime->toArray(),
                    $includeServices,
                    $deletedServiceDowntimes
                );

            case 'DEL_SVC_DOWNTIME':
                $downtime = (new DbBackend())->getDowntimehistoryServicesTable()->getHostAndServiceUuidWithDowntimeByInternalDowntimeId($args['downtime_id'] ?? 0);
                if (empty($downtime)) {
                    return false;
                }
                return $this->logServiceDowntimeDelete(
                    (string)$downtime['Hosts']['uuid'],
                    (string)$downtime['Services']['uuid'],
                    (new Downtime($downtime['DowntimeServices']))->toArray()
                );

            case 'ENABLE_HOST_NOTIFICATIONS':
            case 'DISABLE_HOST_NOTIFICATIONS':
                return $this->logHostNotifications($command === 'ENABLE_HOST_NOTIFICATIONS', $hostUuid, 'hostOnly');

            case 'ENABLE_HOST_SVC_NOTIFICATIONS':
            case 'DISABLE_HOST_SVC_NOTIFICATIONS':
                return $this->logHostNotifications($command === 'ENABLE_HOST_SVC_NOTIFICATIONS', $hostUuid, 'hostAndServices', $command);

            case 'ENABLE_SVC_NOTIFICATIONS':
            case 'DISABLE_SVC_NOTIFICATIONS':
                return $this->logServiceNotifications($command === 'ENABLE_SVC_NOTIFICATIONS', $hostUuid, $serviceUuid);

            case 'ENABLE_HOST_FLAP_DETECTION':
            case 'DISABLE_HOST_FLAP_DETECTION':
                return $this->logHostFlapDetection($command === 'ENABLE_HOST_FLAP_DETECTION', $hostUuid);

            case 'ENABLE_SVC_FLAP_DETECTION':
            case 'DISABLE_SVC_FLAP_DETECTION':
                return $this->logServiceFlapDetection($command === 'ENABLE_SVC_FLAP_DETECTION', $hostUuid, $serviceUuid);

            case 'PROCESS_HOST_CHECK_RESULT':
                return $this->logHostPassiveResult(
                    $hostUuid,
                    (int)($args['status_code'] ?? 2),
                    (string)($args['plugin_output'] ?? ''),
                    false,
                    1
                );

            case 'PROCESS_SERVICE_CHECK_RESULT':
                return $this->logServicePassiveResult(
                    $hostUuid,
                    $serviceUuid,
                    (int)($args['status_code'] ?? 3),
                    (string)($args['plugin_output'] ?? ''),
                    false,
                    1
                );

            case 'ENABLE_HOST_CHECK':
            case 'DISABLE_HOST_CHECK':
                return $this->logHostActiveChecks($command === 'ENABLE_HOST_CHECK', $hostUuid);

            case 'ENABLE_SVC_CHECK':
            case 'DISABLE_SVC_CHECK':
                return $this->logServiceActiveChecks($command === 'ENABLE_SVC_CHECK', $hostUuid, $serviceUuid);

            case 'ENABLE_NOTIFICATIONS':
                return $this->logSystemCommand(EventlogTypes::SYSTEM_NOTIFICATIONS_ENABLE, $command);
            case 'DISABLE_NOTIFICATIONS':
                return $this->logSystemCommand(EventlogTypes::SYSTEM_NOTIFICATIONS_DISABLE, $command);
            case 'ENABLE_FLAP_DETECTION':
                return $this->logSystemCommand(EventlogTypes::SYSTEM_FLAPDETECTION_ENABLE, $command);
            case 'DISABLE_FLAP_DETECTION':
                return $this->logSystemCommand(EventlogTypes::SYSTEM_FLAPDETECTION_DISABLE, $command);
            case 'ENABLE_SERVICE_FRESHNESS_CHECKS':
                return $this->logSystemCommand(EventlogTypes::SYSTEM_FRESHNESS_CHECKS_ENABLE, $command);
            case 'DISABLE_SERVICE_FRESHNESS_CHECKS':
                return $this->logSystemCommand(EventlogTypes::SYSTEM_FRESHNESS_CHECKS_DISABLE, $command);

            case 'SCHEDULE_FORCED_HOST_CHECK':
                return $this->logHostReschedule($hostUuid, 'hostOnly');

            case 'SCHEDULE_FORCED_HOST_SVC_CHECKS':
                return $this->logHostReschedule($hostUuid, 'hostAndServices', $command);

            case 'SCHEDULE_FORCED_SVC_CHECK':
                return $this->logServiceReschedule($hostUuid, $serviceUuid);

            case 'SEND_CUSTOM_HOST_NOTIFICATION':
                return $this->logHostCustomNotification(
                    $hostUuid,
                    (int)($args['options'] ?? 0),
                    (string)($args['comment'] ?? ''),
                    (string)($args['author'] ?? '')
                );

            case 'SEND_CUSTOM_SVC_NOTIFICATION':
                return $this->logServiceCustomNotification(
                    $hostUuid,
                    $serviceUuid,
                    (int)($args['options'] ?? 0),
                    (string)($args['comment'] ?? ''),
                    (string)($args['author'] ?? '')
                );

            default:
                return false;
        }
    }

    /**
     * @param string $hostUuid
     * @param int $start
     * @param int $end
     * @param int $downtimetype 0 = host only, 1 = host incl. services, 2 = triggered, 3 = non triggered
     * @param string $comment
     * @param string $authorInput Free text "author" from the request
     * @param string|null $command Naemon command if it differs from the default of the downtime type (API)
     * @return bool
     */
    public function logHostDowntimeCreate(string $hostUuid, int $start, int $end, int $downtimetype, string $comment, string $authorInput, ?string $command = null): bool {
        return $this->saveHostEvent(EventlogTypes::HOST_DOWNTIME_CREATE, $hostUuid, [
            'command'          => $command ?? self::HOST_DOWNTIME_COMMANDS[$downtimetype] ?? self::HOST_DOWNTIME_COMMANDS[0],
            'author_input'     => $authorInput,
            'comment'          => $comment,
            'start'            => $start,
            'end'              => $end,
            'downtimetype'     => $downtimetype,
            'include_services' => $downtimetype === 1,
        ]);
    }

    /**
     * @param string $hostUuid
     * @param string $serviceUuid
     * @param int $start
     * @param int $end
     * @param string $comment
     * @param string $authorInput Free text "author" from the request
     * @return bool
     */
    public function logServiceDowntimeCreate(string $hostUuid, string $serviceUuid, int $start, int $end, string $comment, string $authorInput): bool {
        return $this->saveServiceEvent(EventlogTypes::SERVICE_DOWNTIME_CREATE, $hostUuid, $serviceUuid, [
            'command'      => 'SCHEDULE_SVC_DOWNTIME',
            'author_input' => $authorInput,
            'comment'      => $comment,
            'start'        => $start,
            'end'          => $end,
        ]);
    }

    /**
     * Logs the acknowledgement of a host problem (ExternalCommands::setHostAck()).
     * With $ackType "hostAndServices" openITCOCKPIT also acknowledges all services of the host that are not Ok.
     * These service acknowledgements are not logged one by one, see data.include_services.
     *
     * @param string $hostUuid
     * @param string $ackType hostOnly or hostAndServices
     * @param string $comment
     * @param string $authorInput Free text "author" from the request
     * @param bool $sticky
     * @param bool $notify
     * @return bool
     */
    public function logHostAckCreate(string $hostUuid, string $ackType, string $comment, string $authorInput, bool $sticky, bool $notify): bool {
        return $this->saveHostEvent(EventlogTypes::HOST_ACK_CREATE, $hostUuid, [
            'command'          => 'ACKNOWLEDGE_HOST_PROBLEM',
            'author_input'     => $authorInput,
            'comment'          => $comment,
            'sticky'           => $sticky,
            'notify'           => $notify,
            'include_services' => $ackType === 'hostAndServices',
        ]);
    }

    /**
     * Logs the acknowledgement of a service problem (ExternalCommands::setServiceAck()).
     *
     * @param string $hostUuid
     * @param string $serviceUuid
     * @param string $comment
     * @param string $authorInput Free text "author" from the request
     * @param bool $sticky
     * @param bool $notify
     * @return bool
     */
    public function logServiceAckCreate(string $hostUuid, string $serviceUuid, string $comment, string $authorInput, bool $sticky, bool $notify): bool {
        return $this->saveServiceEvent(EventlogTypes::SERVICE_ACK_CREATE, $hostUuid, $serviceUuid, [
            'command'      => 'ACKNOWLEDGE_SVC_PROBLEM',
            'author_input' => $authorInput,
            'comment'      => $comment,
            'sticky'       => $sticky,
            'notify'       => $notify,
        ]);
    }

    /**
     * Logs enabling or disabling the notifications of a host
     * (ExternalCommands::enableHostNotifications() / disableHostNotifications()).
     * With $type "hostAndServices" also the notifications of all services of the host get enabled/disabled
     * (ENABLE/DISABLE_HOST_SVC_NOTIFICATIONS, resolved by Naemon). This is stored as data.include_services.
     *
     * @param bool $enable
     * @param string $hostUuid
     * @param string $type hostOnly or hostAndServices
     * @param string|null $command Naemon command if it differs from the default (API)
     * @return bool
     */
    public function logHostNotifications(bool $enable, string $hostUuid, string $type, ?string $command = null): bool {
        $eventType = $enable ? EventlogTypes::HOST_NOTIFICATIONS_ENABLE : EventlogTypes::HOST_NOTIFICATIONS_DISABLE;
        return $this->saveHostEvent($eventType, $hostUuid, [
            'command'          => $command ?? ($enable ? 'ENABLE_HOST_NOTIFICATIONS' : 'DISABLE_HOST_NOTIFICATIONS'),
            'include_services' => $type === 'hostAndServices',
        ]);
    }

    /**
     * Logs enabling or disabling the notifications of a service
     * (ExternalCommands::enableServiceNotifications() / disableServiceNotifications()).
     *
     * @param bool $enable
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return bool
     */
    public function logServiceNotifications(bool $enable, string $hostUuid, string $serviceUuid): bool {
        $eventType = $enable ? EventlogTypes::SERVICE_NOTIFICATIONS_ENABLE : EventlogTypes::SERVICE_NOTIFICATIONS_DISABLE;
        return $this->saveServiceEvent($eventType, $hostUuid, $serviceUuid, [
            'command' => $enable ? 'ENABLE_SVC_NOTIFICATIONS' : 'DISABLE_SVC_NOTIFICATIONS',
        ]);
    }

    /**
     * Logs enabling or disabling the active checks of a host (ENABLE/DISABLE_HOST_CHECK).
     *
     * @param bool $enable
     * @param string $hostUuid
     * @return bool
     */
    public function logHostActiveChecks(bool $enable, string $hostUuid): bool {
        $eventType = $enable ? EventlogTypes::HOST_ACTIVE_CHECKS_ENABLE : EventlogTypes::HOST_ACTIVE_CHECKS_DISABLE;
        return $this->saveHostEvent($eventType, $hostUuid, [
            'command' => $enable ? 'ENABLE_HOST_CHECK' : 'DISABLE_HOST_CHECK',
        ]);
    }

    /**
     * Logs enabling or disabling the active checks of a service (ENABLE/DISABLE_SVC_CHECK).
     *
     * @param bool $enable
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return bool
     */
    public function logServiceActiveChecks(bool $enable, string $hostUuid, string $serviceUuid): bool {
        $eventType = $enable ? EventlogTypes::SERVICE_ACTIVE_CHECKS_ENABLE : EventlogTypes::SERVICE_ACTIVE_CHECKS_DISABLE;
        return $this->saveServiceEvent($eventType, $hostUuid, $serviceUuid, [
            'command' => $enable ? 'ENABLE_SVC_CHECK' : 'DISABLE_SVC_CHECK',
        ]);
    }

    /**
     * Logs an instance wide command without object (e.g. ENABLE/DISABLE_NOTIFICATIONS).
     * Saved with model System, object_id 0 in the root container.
     *
     * @param string $eventType One of the EventlogTypes::SYSTEM_* types
     * @param string $command Naemon command
     * @return bool
     */
    public function logSystemCommand(string $eventType, string $command): bool {
        $data = [
            'command' => $command,
        ];
        return $this->save($eventType, 'System', 0, 'System', $data, [ROOT_CONTAINER]);
    }

    /**
     * Logs enabling or disabling the flap detection of a host (ExternalCommands::enableOrDisableHostFlapdetection()).
     *
     * @param bool $enable
     * @param string $hostUuid
     * @return bool
     */
    public function logHostFlapDetection(bool $enable, string $hostUuid): bool {
        $eventType = $enable ? EventlogTypes::HOST_FLAPDETECTION_ENABLE : EventlogTypes::HOST_FLAPDETECTION_DISABLE;
        return $this->saveHostEvent($eventType, $hostUuid, [
            'command' => $enable ? 'ENABLE_HOST_FLAP_DETECTION' : 'DISABLE_HOST_FLAP_DETECTION',
        ]);
    }

    /**
     * Logs enabling or disabling the flap detection of a service (ExternalCommands::enableOrDisableServiceFlapdetection()).
     *
     * @param bool $enable
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return bool
     */
    public function logServiceFlapDetection(bool $enable, string $hostUuid, string $serviceUuid): bool {
        $eventType = $enable ? EventlogTypes::SERVICE_FLAPDETECTION_ENABLE : EventlogTypes::SERVICE_FLAPDETECTION_DISABLE;
        return $this->saveServiceEvent($eventType, $hostUuid, $serviceUuid, [
            'command' => $enable ? 'ENABLE_SVC_FLAP_DETECTION' : 'DISABLE_SVC_FLAP_DETECTION',
        ]);
    }

    /**
     * Logs a custom host notification (ExternalCommands::sendCustomHostNotification()).
     * The options are a bitmask as Naemon evaluates it (naemon/common.h): 1 = broadcast, 2 = forced, 4 = increment.
     *
     * @param string $hostUuid
     * @param int $options
     * @param string $comment
     * @param string $authorInput Free text "author" from the request
     * @return bool
     */
    public function logHostCustomNotification(string $hostUuid, int $options, string $comment, string $authorInput): bool {
        return $this->saveHostEvent(EventlogTypes::HOST_CUSTOM_NOTIFICATION, $hostUuid, [
            'command'      => 'SEND_CUSTOM_HOST_NOTIFICATION',
            'author_input' => $authorInput,
            'comment'      => $comment,
            'options'      => $options,
            'broadcast'    => ($options & 1) === 1,
            'forced'       => ($options & 2) === 2,
        ]);
    }

    /**
     * Logs a custom service notification (ExternalCommands::sendCustomServiceNotification()).
     * The options are a bitmask as Naemon evaluates it (naemon/common.h): 1 = broadcast, 2 = forced, 4 = increment.
     *
     * @param string $hostUuid
     * @param string $serviceUuid
     * @param int $options
     * @param string $comment
     * @param string $authorInput Free text "author" from the request
     * @return bool
     */
    public function logServiceCustomNotification(string $hostUuid, string $serviceUuid, int $options, string $comment, string $authorInput): bool {
        return $this->saveServiceEvent(EventlogTypes::SERVICE_CUSTOM_NOTIFICATION, $hostUuid, $serviceUuid, [
            'command'      => 'SEND_CUSTOM_SVC_NOTIFICATION',
            'author_input' => $authorInput,
            'comment'      => $comment,
            'options'      => $options,
            'broadcast'    => ($options & 1) === 1,
            'forced'       => ($options & 2) === 2,
        ]);
    }

    /**
     * Logs a forced reschedule of a host check (ExternalCommands::rescheduleHost()).
     * With $type "hostAndServices" openITCOCKPIT also sends SCHEDULE_FORCED_SVC_CHECK for every active service of the host.
     * These service reschedules are not logged one by one, see data.include_services.
     *
     * @param string $hostUuid
     * @param string $type hostOnly or hostAndServices
     * @param string|null $command Naemon command if it differs from the default (API)
     * @return bool
     */
    public function logHostReschedule(string $hostUuid, string $type, ?string $command = null): bool {
        return $this->saveHostEvent(EventlogTypes::HOST_RESCHEDULE, $hostUuid, [
            'command'          => $command ?? 'SCHEDULE_FORCED_HOST_CHECK',
            'include_services' => $type === 'hostAndServices',
        ]);
    }

    /**
     * Logs a forced reschedule of a service check (ExternalCommands::rescheduleService()).
     *
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return bool
     */
    public function logServiceReschedule(string $hostUuid, string $serviceUuid): bool {
        return $this->saveServiceEvent(EventlogTypes::SERVICE_RESCHEDULE, $hostUuid, $serviceUuid, [
            'command' => 'SCHEDULE_FORCED_SVC_CHECK',
        ]);
    }

    /**
     * Logs a passive host check result (ExternalCommands::passiveTransferHostCheckresult()).
     * With $forceHardstate the result is sent $repetitions times (max check attempts), so the host gets into a hard state.
     *
     * @param string $hostUuid
     * @param int $state 0 = Up, 1 = Down, 2 = Unreachable
     * @param string $output Plugin output
     * @param bool $forceHardstate
     * @param int $repetitions
     * @return bool
     */
    public function logHostPassiveResult(string $hostUuid, int $state, string $output, bool $forceHardstate, int $repetitions): bool {
        return $this->saveHostEvent(EventlogTypes::HOST_PASSIVE_RESULT, $hostUuid, [
            'command'         => 'PROCESS_HOST_CHECK_RESULT',
            'state'           => $state,
            'output'          => $output,
            'force_hardstate' => $forceHardstate,
            // How often the check result was sent
            'repetitions'     => ($forceHardstate && $repetitions >= 1) ? $repetitions : 1,
        ]);
    }

    /**
     * Logs a passive service check result (ExternalCommands::passiveTransferServiceCheckresult()).
     * With $forceHardstate the result is sent $repetitions times (max check attempts), so the service gets into a hard state.
     *
     * @param string $hostUuid
     * @param string $serviceUuid
     * @param int $state 0 = Ok, 1 = Warning, 2 = Critical, 3 = Unknown
     * @param string $output Plugin output
     * @param bool $forceHardstate
     * @param int $repetitions
     * @return bool
     */
    public function logServicePassiveResult(string $hostUuid, string $serviceUuid, int $state, string $output, bool $forceHardstate, int $repetitions): bool {
        return $this->saveServiceEvent(EventlogTypes::SERVICE_PASSIVE_RESULT, $hostUuid, $serviceUuid, [
            'command'         => 'PROCESS_SERVICE_CHECK_RESULT',
            'state'           => $state,
            'output'          => $output,
            'force_hardstate' => $forceHardstate,
            // How often the check result was sent
            'repetitions'     => ($forceHardstate && $repetitions >= 1) ? $repetitions : 1,
        ]);
    }

    /**
     * Logs the deletion of a host acknowledgement (AcknowledgementsController::delete).
     *
     * @param string $hostUuid
     * @param array $acknowledgement Latest Statusengine acknowledgement of the host (toArray()), empty if not found
     * @return bool
     */
    public function logHostAckDelete(string $hostUuid, array $acknowledgement): bool {
        return $this->saveHostEvent(EventlogTypes::HOST_ACK_DELETE, $hostUuid, [
            'command'    => 'REMOVE_HOST_ACKNOWLEDGEMENT',
            // Author of the deleted acknowledgement (free text), not the user who deleted it
            'ack_author' => (string)($acknowledgement['author_name'] ?? ''),
            'comment'    => (string)($acknowledgement['comment_data'] ?? ''),
            'entry_time' => (int)($acknowledgement['entry_time'] ?? 0),
            'sticky'     => (int)($acknowledgement['is_sticky'] ?? 0) > 0,
            'notify'     => (int)($acknowledgement['notify_contacts'] ?? 0) > 0,
        ]);
    }

    /**
     * Logs the deletion of a service acknowledgement (AcknowledgementsController::delete with serviceId).
     *
     * @param string $hostUuid
     * @param string $serviceUuid
     * @param array $acknowledgement Latest Statusengine acknowledgement of the service (toArray()), empty if not found
     * @return bool
     */
    public function logServiceAckDelete(string $hostUuid, string $serviceUuid, array $acknowledgement): bool {
        return $this->saveServiceEvent(EventlogTypes::SERVICE_ACK_DELETE, $hostUuid, $serviceUuid, [
            'command'    => 'REMOVE_SVC_ACKNOWLEDGEMENT',
            // Author of the deleted acknowledgement (free text), not the user who deleted it
            'ack_author' => (string)($acknowledgement['author_name'] ?? ''),
            'comment'    => (string)($acknowledgement['comment_data'] ?? ''),
            'entry_time' => (int)($acknowledgement['entry_time'] ?? 0),
            'sticky'     => (int)($acknowledgement['is_sticky'] ?? 0) > 0,
            'notify'     => (int)($acknowledgement['notify_contacts'] ?? 0) > 0,
        ]);
    }

    /**
     * Logs the deletion of a host downtime (DowntimesController::delete).
     * If $includeServices is true, the service downtimes of the host that belong to this downtime got deleted as well.
     * $includeServices and $deletedServiceDowntimes are null if unknown (ExternalCommands only knows the single job),
     * then they are not stored.
     *
     * @param string $hostUuid
     * @param array $downtime Downtime::toArray() without UserTime (timestamps as integer)
     * @param bool|null $includeServices
     * @param int|null $deletedServiceDowntimes Number of deleted service downtimes
     * @return bool
     */
    public function logHostDowntimeDelete(string $hostUuid, array $downtime, ?bool $includeServices = null, ?int $deletedServiceDowntimes = null): bool {
        $data = [
            // Statusengine command, finds the downtime by host, start, end and comment
            'command'                   => 'delete_downtime',
            'internal_downtime_id'      => (int)($downtime['internalDowntimeId'] ?? 0),
            // Author of the deleted downtime (free text), not the user who deleted it
            'downtime_author'           => (string)($downtime['authorName'] ?? ''),
            'comment'                   => (string)($downtime['commentData'] ?? ''),
            'start'                     => (int)($downtime['scheduledStartTime'] ?? 0),
            'end'                       => (int)($downtime['scheduledEndTime'] ?? 0),
        ];
        if ($includeServices !== null) {
            $data['include_services'] = $includeServices;
            $data['deleted_service_downtimes'] = (int)$deletedServiceDowntimes;
        }
        return $this->saveHostEvent(EventlogTypes::HOST_DOWNTIME_DELETE, $hostUuid, $data);
    }

    /**
     * Logs the deletion of a single service downtime (DowntimesController::delete with type service).
     * Service downtimes that get deleted together with their host downtime are not logged one by one,
     * see data.deleted_service_downtimes of host_downtime_delete.
     *
     * @param string $hostUuid
     * @param string $serviceUuid
     * @param array $downtime Downtime::toArray() without UserTime (timestamps as integer)
     * @return bool
     */
    public function logServiceDowntimeDelete(string $hostUuid, string $serviceUuid, array $downtime): bool {
        return $this->saveServiceEvent(EventlogTypes::SERVICE_DOWNTIME_DELETE, $hostUuid, $serviceUuid, [
            // Statusengine command, finds the downtime by host, service, start, end and comment
            'command'              => 'delete_downtime',
            'internal_downtime_id' => (int)($downtime['internalDowntimeId'] ?? 0),
            // Author of the deleted downtime (free text), not the user who deleted it
            'downtime_author'      => (string)($downtime['authorName'] ?? ''),
            'comment'              => (string)($downtime['commentData'] ?? ''),
            'start'                => (int)($downtime['scheduledStartTime'] ?? 0),
            'end'                  => (int)($downtime['scheduledEndTime'] ?? 0),
        ]);
    }

    /**
     * Saves an event for a service. Name is "Host/Service".
     * Containers are the ones of the service's host (primary container plus all sharing containers).
     *
     * @param string $type
     * @param string $hostUuid
     * @param string $serviceUuid
     * @param array $data
     * @return bool
     */
    private function saveServiceEvent(string $type, string $hostUuid, string $serviceUuid, array $data): bool {
        /** @var ServicesTable $ServicesTable */
        $ServicesTable = TableRegistry::getTableLocator()->get('Services');

        $service = $ServicesTable->find()
            ->select([
                'Services.id',
                'Services.uuid',
                'Services.name',
                'Servicetemplates.name',
                'Hosts.id',
                'Hosts.uuid',
                'Hosts.name',
                'Hosts.container_id',
            ])
            ->contain([
                'Servicetemplates',
                'Hosts' => [
                    'HostsToContainersSharing'
                ],
            ])
            ->where([
                'Services.uuid' => $serviceUuid,
                'Hosts.uuid'    => $hostUuid,
            ])
            ->first();

        if ($service === null) {
            Log::error(sprintf('ExternalCommandEventlogger: Service %s on host %s not found, could not log %s', $serviceUuid, $hostUuid, $type));
            return false;
        }

        /** @var Host $host */
        $host = $service->host;
        $serviceName = $service->name;
        if ($serviceName === null || $serviceName === '') {
            $serviceName = $service->servicetemplate->name;
        }

        $data = array_merge([
            'host_uuid'    => $host->uuid,
            'service_uuid' => $service->uuid,
        ], $data);

        return $this->save($type, 'Service', (int)$service->id, sprintf('%s/%s', $host->name, $serviceName), $data, $host->getContainerIds());
    }

    /**
     * Saves an event for a host. Containers are the host's primary container plus all sharing containers.
     *
     * @param string $type
     * @param string $hostUuid
     * @param array $data
     * @return bool
     */
    private function saveHostEvent(string $type, string $hostUuid, array $data): bool {
        /** @var HostsTable $HostsTable */
        $HostsTable = TableRegistry::getTableLocator()->get('Hosts');

        /** @var Host|null $host */
        $host = $HostsTable->find()
            ->select([
                'Hosts.id',
                'Hosts.uuid',
                'Hosts.name',
                'Hosts.container_id',
            ])
            ->contain([
                'HostsToContainersSharing',
            ])
            ->where([
                'Hosts.uuid' => $hostUuid
            ])
            ->first();

        if ($host === null) {
            Log::error(sprintf('ExternalCommandEventlogger: Host %s not found, could not log %s', $hostUuid, $type));
            return false;
        }

        $data = array_merge([
            'host_uuid' => $host->uuid,
        ], $data);

        return $this->save($type, 'Host', (int)$host->id, (string)$host->name, $data, $host->getContainerIds());
    }

    /**
     * @param string $type
     * @param string $model
     * @param int $objectId
     * @param string $name
     * @param array $data
     * @param int[] $containerIds
     * @return bool
     */
    private function save(string $type, string $model, int $objectId, string $name, array $data, array $containerIds): bool {
        /** @var EventlogsTable $EventlogsTable */
        $EventlogsTable = TableRegistry::getTableLocator()->get('Eventlogs');

        return $EventlogsTable->saveNewEntity(
            $type,
            $model,
            $objectId,
            $name,
            json_encode($data),
            array_values($containerIds),
            $this->userId
        );
    }
}
