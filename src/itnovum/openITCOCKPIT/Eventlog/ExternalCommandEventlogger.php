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
use App\Model\Table\ContainersTable;
use App\Model\Table\EventlogsTable;
use App\Model\Table\HostgroupsTable;
use App\Model\Table\HostsTable;
use App\Model\Table\ServicesTable;
use Authentication\IdentityInterface;
use Cake\Core\Plugin;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use itnovum\openITCOCKPIT\Core\DbBackend;
use itnovum\openITCOCKPIT\Core\HoststatusFields;
use itnovum\openITCOCKPIT\Core\ServicestatusFields;

/**
 * ITC-3897
 * Writes user executed external commands into the event log.
 *
 * The user is always the authenticated user. The free text "author" field of an external command
 * is only stored for information as data.author_input.
 *
 * Logging must never prevent the execution of a command. All errors are caught and only logged.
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

    private ?string $userName;

    private ?string $userEmail;

    /**
     * @var string Where the command came from, e.g. submit_bulk_naemon
     */
    private string $source;

    /**
     * @param IdentityInterface $identity The authenticated user
     * @param string $source
     */
    public function __construct(IdentityInterface $identity, string $source) {
        $this->userId = $identity->get('id') !== null ? (int)$identity->get('id') : null;
        $this->userName = trim(sprintf('%s %s', $identity->get('firstname'), $identity->get('lastname')));
        $this->userEmail = $identity->get('email');
        $this->source = $source;
    }

    /**
     * Logs a single entry of NagiosModule/CmdController::submit_bulk_naemon().
     * Commands that are not supported (yet) are ignored.
     *
     * @param array $value One entry of the submit_bulk_naemon request
     * @return bool
     */
    public function logSubmitBulkNaemon(array $value): bool {
        try {
            switch ($value['command'] ?? null) {
                case 'submitHostDowntime':
                    return $this->logHostDowntimeCreate(
                        (string)$value['hostUuid'],
                        (int)$value['start'],
                        (int)$value['end'],
                        (int)($value['downtimetype'] ?? 0),
                        (string)($value['comment'] ?? ''),
                        (string)($value['author'] ?? '')
                    );

                case 'submitServiceDowntime':
                    return $this->logServiceDowntimeCreate(
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid'],
                        (int)$value['start'],
                        (int)$value['end'],
                        (string)($value['comment'] ?? ''),
                        (string)($value['author'] ?? '')
                    );

                case 'submitHoststateAck':
                    return $this->logHostAckCreate(
                        (string)$value['hostUuid'],
                        (string)($value['hostAckType'] ?? 'hostOnly'),
                        (string)($value['comment'] ?? ''),
                        (string)($value['author'] ?? ''),
                        (int)($value['sticky'] ?? 0) > 0,
                        (bool)($value['notify'] ?? true)
                    );

                case 'submitServicestateAck':
                    return $this->logServiceAckCreate(
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid'],
                        (string)($value['comment'] ?? ''),
                        (string)($value['author'] ?? ''),
                        (int)($value['sticky'] ?? 0) > 0,
                        (bool)($value['notify'] ?? true)
                    );

                case 'submitEnableHostNotifications':
                    return $this->logHostNotifications(
                        true,
                        (string)$value['hostUuid'],
                        (string)($value['type'] ?? 'hostOnly')
                    );

                case 'submitDisableHostNotifications':
                    return $this->logHostNotifications(
                        false,
                        (string)$value['hostUuid'],
                        (string)($value['type'] ?? 'hostOnly')
                    );

                case 'submitEnableServiceNotifications':
                    return $this->logServiceNotifications(
                        true,
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid']
                    );

                case 'submitDisableServiceNotifications':
                    return $this->logServiceNotifications(
                        false,
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid']
                    );

                case 'enableOrDisableHostFlapdetection':
                    return $this->logHostFlapDetection(
                        (int)($value['condition'] ?? 1) === 1,
                        (string)$value['hostUuid']
                    );

                case 'enableOrDisableServiceFlapdetection':
                    return $this->logServiceFlapDetection(
                        (int)($value['condition'] ?? 1) === 1,
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid']
                    );

                case 'sendCustomHostNotification':
                    return $this->logHostCustomNotification(
                        (string)$value['hostUuid'],
                        (int)($value['options'] ?? 0),
                        (string)($value['comment'] ?? ''),
                        (string)($value['author'] ?? '')
                    );

                case 'sendCustomServiceNotification':
                    return $this->logServiceCustomNotification(
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid'],
                        (int)($value['options'] ?? 0),
                        (string)($value['comment'] ?? ''),
                        (string)($value['author'] ?? '')
                    );

                case 'rescheduleHost':
                    return $this->logHostReschedule(
                        (string)$value['hostUuid'],
                        (string)($value['type'] ?? 'hostOnly')
                    );

                case 'rescheduleService':
                    return $this->logServiceReschedule(
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid']
                    );

                case 'commitPassiveResult':
                    return $this->logHostPassiveResult(
                        (string)$value['hostUuid'],
                        (int)($value['status_code'] ?? 2),
                        (string)($value['plugin_output'] ?? ''),
                        (bool)($value['forceHardstate'] ?? false),
                        (int)($value['maxCheckAttempts'] ?? 1)
                    );

                case 'commitPassiveServiceResult':
                    return $this->logServicePassiveResult(
                        (string)$value['hostUuid'],
                        (string)$value['serviceUuid'],
                        (int)($value['status_code'] ?? 2),
                        (string)($value['plugin_output'] ?? ''),
                        (bool)($value['forceHardstate'] ?? false),
                        (int)($value['maxCheckAttempts'] ?? 1)
                    );

                default:
                    return false;
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s: %s', $value['command'] ?? 'unknown', $e->getMessage()));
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
     * @return bool
     */
    public function logHostDowntimeCreate(string $hostUuid, int $start, int $end, int $downtimetype, string $comment, string $authorInput): bool {
        try {
            return $this->saveHostEvent(EventlogTypes::HOST_DOWNTIME_CREATE, $hostUuid, [
                'command'          => self::HOST_DOWNTIME_COMMANDS[$downtimetype] ?? self::HOST_DOWNTIME_COMMANDS[0],
                'author_input'     => $authorInput,
                'comment'          => $comment,
                'start'            => $start,
                'end'              => $end,
                'downtimetype'     => $downtimetype,
                'include_services' => $downtimetype === 1,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', EventlogTypes::HOST_DOWNTIME_CREATE, $hostUuid, $e->getMessage()));
            return false;
        }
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
        try {
            return $this->saveServiceEvent(EventlogTypes::SERVICE_DOWNTIME_CREATE, $hostUuid, $serviceUuid, [
                'command'      => 'SCHEDULE_SVC_DOWNTIME',
                'author_input' => $authorInput,
                'comment'      => $comment,
                'start'        => $start,
                'end'          => $end,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', EventlogTypes::SERVICE_DOWNTIME_CREATE, $serviceUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs the acknowledgement of a host problem (ExternalCommands::setHostAck()).
     * With $ackType "hostAndServices" openITCOCKPIT also acknowledges all services of the host that are not Ok.
     * These service acknowledgements are not logged one by one, see data.include_services.
     *
     * Naemon silently ignores the acknowledgement if the host is Up, there is no feedback to openITCOCKPIT.
     * Therefore the current host state is stored as data.host_state (null if unknown).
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
        try {
            return $this->saveHostEvent(EventlogTypes::HOST_ACK_CREATE, $hostUuid, [
                'command'          => 'ACKNOWLEDGE_HOST_PROBLEM',
                'author_input'     => $authorInput,
                'comment'          => $comment,
                'sticky'           => $sticky,
                'notify'           => $notify,
                'include_services' => $ackType === 'hostAndServices',
                'host_state'       => $this->getCurrentHostState($hostUuid),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', EventlogTypes::HOST_ACK_CREATE, $hostUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs the acknowledgement of a service problem (ExternalCommands::setServiceAck()).
     *
     * Naemon silently ignores the acknowledgement if the service is Ok, there is no feedback to openITCOCKPIT.
     * Therefore the current service state is stored as data.service_state (null if unknown).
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
        try {
            return $this->saveServiceEvent(EventlogTypes::SERVICE_ACK_CREATE, $hostUuid, $serviceUuid, [
                'command'       => 'ACKNOWLEDGE_SVC_PROBLEM',
                'author_input'  => $authorInput,
                'comment'       => $comment,
                'sticky'        => $sticky,
                'notify'        => $notify,
                'service_state' => $this->getCurrentServiceState($serviceUuid),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', EventlogTypes::SERVICE_ACK_CREATE, $serviceUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs enabling or disabling the notifications of a host
     * (ExternalCommands::enableHostNotifications() / disableHostNotifications()).
     * With $type "hostAndServices" also the notifications of all services of the host get enabled/disabled
     * (ENABLE/DISABLE_HOST_SVC_NOTIFICATIONS, resolved by Naemon). This is stored as data.include_services.
     *
     * data.notifications_enabled_before is the host's notification state when the command was sent (null if unknown).
     * If it already matches, the command does not change anything for the host.
     *
     * @param bool $enable
     * @param string $hostUuid
     * @param string $type hostOnly or hostAndServices
     * @return bool
     */
    public function logHostNotifications(bool $enable, string $hostUuid, string $type): bool {
        $eventType = $enable ? EventlogTypes::HOST_NOTIFICATIONS_ENABLE : EventlogTypes::HOST_NOTIFICATIONS_DISABLE;
        try {
            return $this->saveHostEvent($eventType, $hostUuid, [
                'command'                      => $enable ? 'ENABLE_HOST_NOTIFICATIONS' : 'DISABLE_HOST_NOTIFICATIONS',
                'include_services'             => $type === 'hostAndServices',
                'notifications_enabled_before' => $this->getHostNotificationsEnabled($hostUuid),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', $eventType, $hostUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs enabling or disabling the notifications of a service
     * (ExternalCommands::enableServiceNotifications() / disableServiceNotifications()).
     *
     * data.notifications_enabled_before is the service's notification state when the command was sent (null if unknown).
     * If it already matches, the command does not change anything.
     *
     * @param bool $enable
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return bool
     */
    public function logServiceNotifications(bool $enable, string $hostUuid, string $serviceUuid): bool {
        $eventType = $enable ? EventlogTypes::SERVICE_NOTIFICATIONS_ENABLE : EventlogTypes::SERVICE_NOTIFICATIONS_DISABLE;
        try {
            return $this->saveServiceEvent($eventType, $hostUuid, $serviceUuid, [
                'command'                      => $enable ? 'ENABLE_SVC_NOTIFICATIONS' : 'DISABLE_SVC_NOTIFICATIONS',
                'notifications_enabled_before' => $this->getServiceNotificationsEnabled($serviceUuid),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', $eventType, $serviceUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs enabling or disabling the flap detection of a host (ExternalCommands::enableOrDisableHostFlapdetection()).
     *
     * data.flap_detection_enabled_before is the host's flap detection state when the command was sent (null if unknown).
     * If it already matches, the command does not change anything.
     *
     * @param bool $enable
     * @param string $hostUuid
     * @return bool
     */
    public function logHostFlapDetection(bool $enable, string $hostUuid): bool {
        $eventType = $enable ? EventlogTypes::HOST_FLAPDETECTION_ENABLE : EventlogTypes::HOST_FLAPDETECTION_DISABLE;
        try {
            return $this->saveHostEvent($eventType, $hostUuid, [
                'command'                       => $enable ? 'ENABLE_HOST_FLAP_DETECTION' : 'DISABLE_HOST_FLAP_DETECTION',
                'flap_detection_enabled_before' => $this->getHostFlapDetectionEnabled($hostUuid),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', $eventType, $hostUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs enabling or disabling the flap detection of a service (ExternalCommands::enableOrDisableServiceFlapdetection()).
     *
     * data.flap_detection_enabled_before is the service's flap detection state when the command was sent (null if unknown).
     * If it already matches, the command does not change anything.
     *
     * @param bool $enable
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return bool
     */
    public function logServiceFlapDetection(bool $enable, string $hostUuid, string $serviceUuid): bool {
        $eventType = $enable ? EventlogTypes::SERVICE_FLAPDETECTION_ENABLE : EventlogTypes::SERVICE_FLAPDETECTION_DISABLE;
        try {
            return $this->saveServiceEvent($eventType, $hostUuid, $serviceUuid, [
                'command'                       => $enable ? 'ENABLE_SVC_FLAP_DETECTION' : 'DISABLE_SVC_FLAP_DETECTION',
                'flap_detection_enabled_before' => $this->getServiceFlapDetectionEnabled($serviceUuid),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', $eventType, $serviceUuid, $e->getMessage()));
            return false;
        }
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
        try {
            return $this->saveHostEvent(EventlogTypes::HOST_CUSTOM_NOTIFICATION, $hostUuid, [
                'command'      => 'SEND_CUSTOM_HOST_NOTIFICATION',
                'author_input' => $authorInput,
                'comment'      => $comment,
                'options'      => $options,
                'broadcast'    => ($options & 1) === 1,
                'forced'       => ($options & 2) === 2,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', EventlogTypes::HOST_CUSTOM_NOTIFICATION, $hostUuid, $e->getMessage()));
            return false;
        }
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
        try {
            return $this->saveServiceEvent(EventlogTypes::SERVICE_CUSTOM_NOTIFICATION, $hostUuid, $serviceUuid, [
                'command'      => 'SEND_CUSTOM_SVC_NOTIFICATION',
                'author_input' => $authorInput,
                'comment'      => $comment,
                'options'      => $options,
                'broadcast'    => ($options & 1) === 1,
                'forced'       => ($options & 2) === 2,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', EventlogTypes::SERVICE_CUSTOM_NOTIFICATION, $serviceUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs a forced reschedule of a host check (ExternalCommands::rescheduleHost()).
     * With $type "hostAndServices" openITCOCKPIT also sends SCHEDULE_FORCED_SVC_CHECK for every active service of the host.
     * These service reschedules are not logged one by one, see data.include_services.
     *
     * @param string $hostUuid
     * @param string $type hostOnly or hostAndServices
     * @return bool
     */
    public function logHostReschedule(string $hostUuid, string $type): bool {
        try {
            return $this->saveHostEvent(EventlogTypes::HOST_RESCHEDULE, $hostUuid, [
                'command'          => 'SCHEDULE_FORCED_HOST_CHECK',
                'include_services' => $type === 'hostAndServices',
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', EventlogTypes::HOST_RESCHEDULE, $hostUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs a forced reschedule of a service check (ExternalCommands::rescheduleService()).
     *
     * ExternalCommands::rescheduleService() only sends the command if active checks are enabled for the service (ITC-2525),
     * but returns true anyway. Therefore data.active_checks_enabled is stored (null if unknown).
     *
     * @param string $hostUuid
     * @param string $serviceUuid
     * @return bool
     */
    public function logServiceReschedule(string $hostUuid, string $serviceUuid): bool {
        try {
            $activeChecksEnabled = null;
            try {
                /** @var ServicesTable $ServicesTable */
                $ServicesTable = TableRegistry::getTableLocator()->get('Services');
                $service = $ServicesTable->getServiceForRescheduling($serviceUuid);
                if (!empty($service)) {
                    $activeChecksEnabled = (bool)$service->getValueOf('active_checks_enabled');
                }
            } catch (\Throwable $e) {
                Log::error(sprintf('ExternalCommandEventlogger: Could not read active checks of service %s: %s', $serviceUuid, $e->getMessage()));
            }

            return $this->saveServiceEvent(EventlogTypes::SERVICE_RESCHEDULE, $hostUuid, $serviceUuid, [
                'command'               => 'SCHEDULE_FORCED_SVC_CHECK',
                'active_checks_enabled' => $activeChecksEnabled,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', EventlogTypes::SERVICE_RESCHEDULE, $serviceUuid, $e->getMessage()));
            return false;
        }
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
        try {
            return $this->saveHostEvent(EventlogTypes::HOST_PASSIVE_RESULT, $hostUuid, [
                'command'         => 'PROCESS_HOST_CHECK_RESULT',
                'state'           => $state,
                'output'          => $output,
                'force_hardstate' => $forceHardstate,
                // How often the check result was sent
                'repetitions'     => ($forceHardstate && $repetitions >= 1) ? $repetitions : 1,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', EventlogTypes::HOST_PASSIVE_RESULT, $hostUuid, $e->getMessage()));
            return false;
        }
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
        try {
            return $this->saveServiceEvent(EventlogTypes::SERVICE_PASSIVE_RESULT, $hostUuid, $serviceUuid, [
                'command'         => 'PROCESS_SERVICE_CHECK_RESULT',
                'state'           => $state,
                'output'          => $output,
                'force_hardstate' => $forceHardstate,
                // How often the check result was sent
                'repetitions'     => ($forceHardstate && $repetitions >= 1) ? $repetitions : 1,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', EventlogTypes::SERVICE_PASSIVE_RESULT, $serviceUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs the deletion of a host acknowledgement (AcknowledgementsController::delete).
     *
     * @param string $hostUuid
     * @param array $acknowledgement Latest Statusengine acknowledgement of the host (toArray()), empty if not found
     * @return bool
     */
    public function logHostAckDelete(string $hostUuid, array $acknowledgement): bool {
        try {
            return $this->saveHostEvent(EventlogTypes::HOST_ACK_DELETE, $hostUuid, [
                'command'    => 'REMOVE_HOST_ACKNOWLEDGEMENT',
                // Author of the deleted acknowledgement (free text), not the user who deleted it
                'ack_author' => (string)($acknowledgement['author_name'] ?? ''),
                'comment'    => (string)($acknowledgement['comment_data'] ?? ''),
                'entry_time' => (int)($acknowledgement['entry_time'] ?? 0),
                'sticky'     => (int)($acknowledgement['is_sticky'] ?? 0) > 0,
                'notify'     => (int)($acknowledgement['notify_contacts'] ?? 0) > 0,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', EventlogTypes::HOST_ACK_DELETE, $hostUuid, $e->getMessage()));
            return false;
        }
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
        try {
            return $this->saveServiceEvent(EventlogTypes::SERVICE_ACK_DELETE, $hostUuid, $serviceUuid, [
                'command'    => 'REMOVE_SVC_ACKNOWLEDGEMENT',
                // Author of the deleted acknowledgement (free text), not the user who deleted it
                'ack_author' => (string)($acknowledgement['author_name'] ?? ''),
                'comment'    => (string)($acknowledgement['comment_data'] ?? ''),
                'entry_time' => (int)($acknowledgement['entry_time'] ?? 0),
                'sticky'     => (int)($acknowledgement['is_sticky'] ?? 0) > 0,
                'notify'     => (int)($acknowledgement['notify_contacts'] ?? 0) > 0,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', EventlogTypes::SERVICE_ACK_DELETE, $serviceUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs a downtime for all hosts of a host group (Systemdowntimes/addHostgroupdowntime).
     * openITCOCKPIT resolves the hosts (incl. hosts of the host group's host templates) and sends one host downtime
     * per host (ExternalCommands::setHostgroupDowntime()). These are not logged one by one, see data.host_count.
     * The event is saved for the container the host group belongs to.
     *
     * @param int $hostgroupId
     * @param int $start
     * @param int $end
     * @param int $downtimetype 0 = host only, 1 = host incl. services, 2 = triggered, 3 = non triggered
     * @param string $comment
     * @param string $authorInput
     * @return bool
     */
    public function logHostgroupDowntimeCreate(int $hostgroupId, int $start, int $end, int $downtimetype, string $comment, string $authorInput): bool {
        try {
            /** @var HostgroupsTable $HostgroupsTable */
            $HostgroupsTable = TableRegistry::getTableLocator()->get('Hostgroups');
            $hosts = $HostgroupsTable->getHostsByHostgroupUuidForExternalcommandsIncludeingHosttemplateHosts(
                $HostgroupsTable->getHostgroupUuidById($hostgroupId)
            );

            return $this->saveHostgroupEvent(EventlogTypes::HOSTGROUP_DOWNTIME_CREATE, $hostgroupId, [
                'command'          => self::HOST_DOWNTIME_COMMANDS[$downtimetype] ?? self::HOST_DOWNTIME_COMMANDS[0],
                'author_input'     => $authorInput,
                'comment'          => $comment,
                'start'            => $start,
                'end'              => $end,
                'downtimetype'     => $downtimetype,
                'include_services' => $downtimetype === 1,
                'host_count'       => count($hosts['hosts'] ?? []),
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host group %s: %s', EventlogTypes::HOSTGROUP_DOWNTIME_CREATE, $hostgroupId, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs a downtime for all hosts of a container (Systemdowntimes/addContainerdowntime).
     * The controller resolves the hosts (optionally recursive) and sends one host downtime per host.
     * These are not logged one by one, see data.host_count.
     *
     * @param int $containerId
     * @param bool $isRecursive
     * @param int $hostCount Number of hosts that got a downtime
     * @param int $start
     * @param int $end
     * @param int $downtimetype 0 = host only, 1 = host incl. services, 2 = triggered, 3 = non triggered
     * @param string $comment
     * @param string $authorInput
     * @return bool
     */
    public function logContainerDowntimeCreate(int $containerId, bool $isRecursive, int $hostCount, int $start, int $end, int $downtimetype, string $comment, string $authorInput): bool {
        try {
            return $this->saveContainerEvent(EventlogTypes::CONTAINER_DOWNTIME_CREATE, $containerId, [
                'command'          => self::HOST_DOWNTIME_COMMANDS[$downtimetype] ?? self::HOST_DOWNTIME_COMMANDS[0],
                'author_input'     => $authorInput,
                'comment'          => $comment,
                'start'            => $start,
                'end'              => $end,
                'downtimetype'     => $downtimetype,
                'include_services' => $downtimetype === 1,
                'is_recursive'     => $isRecursive,
                'host_count'       => $hostCount,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for container %s: %s', EventlogTypes::CONTAINER_DOWNTIME_CREATE, $containerId, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs creating or deleting a recurring downtime (Systemdowntimes/add*downtime with is_recurring, Systemdowntimes/delete).
     * Recurring downtimes are only stored in the systemdowntimes table, the RecurringDowntimesCommand cronjob sends the
     * downtimes to the monitoring engine later. Therefore there is no data.command.
     *
     * The event is saved for the object of the recurring downtime (host, service, host group or container).
     * data.from_time is the start time as stored in the database (server time, see data.timezone).
     *
     * @param bool $create
     * @param array $systemdowntime Systemdowntime entity as array (from_time already in server time)
     * @return bool
     */
    public function logRecurringDowntime(bool $create, array $systemdowntime): bool {
        $objectTypeId = (int)($systemdowntime['objecttype_id'] ?? 0);
        $eventTypes = [
            OBJECT_HOST      => [EventlogTypes::HOST_RECURRING_DOWNTIME_CREATE, EventlogTypes::HOST_RECURRING_DOWNTIME_DELETE],
            OBJECT_SERVICE   => [EventlogTypes::SERVICE_RECURRING_DOWNTIME_CREATE, EventlogTypes::SERVICE_RECURRING_DOWNTIME_DELETE],
            OBJECT_HOSTGROUP => [EventlogTypes::HOSTGROUP_RECURRING_DOWNTIME_CREATE, EventlogTypes::HOSTGROUP_RECURRING_DOWNTIME_DELETE],
            OBJECT_NODE      => [EventlogTypes::CONTAINER_RECURRING_DOWNTIME_CREATE, EventlogTypes::CONTAINER_RECURRING_DOWNTIME_DELETE],
            OBJECT_SATELLITE => [EventlogTypes::SATELLITE_RECURRING_DOWNTIME_CREATE, EventlogTypes::SATELLITE_RECURRING_DOWNTIME_DELETE],
        ];
        if (!isset($eventTypes[$objectTypeId])) {
            return false;
        }
        $eventType = $eventTypes[$objectTypeId][$create ? 0 : 1];

        try {
            $objectId = (int)($systemdowntime['object_id'] ?? 0);
            $downtimetype = (int)($systemdowntime['downtimetype_id'] ?? 0);

            $weekdays = [];
            if (!empty($systemdowntime['weekdays'])) {
                $weekdays = array_map('intval', explode(',', (string)$systemdowntime['weekdays']));
                // Stored in the order they were selected in the form
                sort($weekdays);
            }

            $data = [
                'systemdowntime_id' => isset($systemdowntime['id']) ? (int)$systemdowntime['id'] : null,
                // Like other deletions: the author of the deleted downtime is not the user who deleted it
                ($create ? 'author_input' : 'downtime_author') => (string)($systemdowntime['author'] ?? ''),
                'comment'           => (string)($systemdowntime['comment'] ?? ''),
                'weekdays'          => $weekdays,
                'day_of_month'      => (string)($systemdowntime['day_of_month'] ?? ''),
                'from_time'         => (string)($systemdowntime['from_time'] ?? ''),
                'timezone'          => date_default_timezone_get(),
                'duration'          => (int)($systemdowntime['duration'] ?? 0), // minutes
            ];

            switch ($objectTypeId) {
                case OBJECT_HOST:
                    /** @var HostsTable $HostsTable */
                    $HostsTable = TableRegistry::getTableLocator()->get('Hosts');
                    $data['object_type'] = 'host';
                    $data['downtimetype'] = $downtimetype;
                    $data['include_services'] = $downtimetype === 1;
                    return $this->saveHostEvent($eventType, (string)$HostsTable->getHostUuidById($objectId), $data);

                case OBJECT_SERVICE:
                    /** @var ServicesTable $ServicesTable */
                    $ServicesTable = TableRegistry::getTableLocator()->get('Services');
                    $service = $ServicesTable->getServiceByIdForDowntimeCreation($objectId);
                    $data['object_type'] = 'service';
                    return $this->saveServiceEvent($eventType, (string)$service->get('host')->get('uuid'), (string)$service->get('uuid'), $data);

                case OBJECT_HOSTGROUP:
                    $data['object_type'] = 'hostgroup';
                    $data['downtimetype'] = $downtimetype;
                    $data['include_services'] = $downtimetype === 1;
                    return $this->saveHostgroupEvent($eventType, $objectId, $data);

                case OBJECT_NODE:
                    $data['object_type'] = 'container';
                    $data['downtimetype'] = $downtimetype;
                    $data['include_services'] = $downtimetype === 1;
                    $data['is_recursive'] = (int)($systemdowntime['is_recursive'] ?? 0) === 1;
                    return $this->saveContainerEvent($eventType, $objectId, $data);

                case OBJECT_SATELLITE:
                    $data['object_type'] = 'satellite';
                    $data['downtimetype'] = $downtimetype;
                    $data['include_services'] = $downtimetype === 1;
                    return $this->saveSatelliteEvent($eventType, $objectId, $data);

                default:
                    return false;
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for systemdowntime %s: %s', $eventType, $systemdowntime['id'] ?? 'new', $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs a downtime for all hosts of a satellite (DistributeModule: Satellites/addSatelliteDowntime).
     * The controller sends one host downtime per host the user has write permissions for.
     * These are not logged one by one, see data.host_count.
     *
     * @param int $satelliteId
     * @param int $hostCount Number of hosts that got a downtime
     * @param int $start
     * @param int $end
     * @param int $downtimetype 0 = host only, 1 = host incl. services, 2 = triggered, 3 = non triggered
     * @param string $comment
     * @param string $authorInput
     * @return bool
     */
    public function logSatelliteDowntimeCreate(int $satelliteId, int $hostCount, int $start, int $end, int $downtimetype, string $comment, string $authorInput): bool {
        try {
            return $this->saveSatelliteEvent(EventlogTypes::SATELLITE_DOWNTIME_CREATE, $satelliteId, [
                'command'          => self::HOST_DOWNTIME_COMMANDS[$downtimetype] ?? self::HOST_DOWNTIME_COMMANDS[0],
                'author_input'     => $authorInput,
                'comment'          => $comment,
                'start'            => $start,
                'end'              => $end,
                'downtimetype'     => $downtimetype,
                'include_services' => $downtimetype === 1,
                'host_count'       => $hostCount,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for satellite %s: %s', EventlogTypes::SATELLITE_DOWNTIME_CREATE, $satelliteId, $e->getMessage()));
            return false;
        }
    }

    /**
     * Logs the deletion of a host downtime (DowntimesController::delete).
     * If $includeServices is true, the service downtimes of the host that belong to this downtime got deleted as well.
     *
     * @param string $hostUuid
     * @param array $downtime Downtime::toArray() without UserTime (timestamps as integer)
     * @param bool $includeServices
     * @param int $deletedServiceDowntimes Number of deleted service downtimes
     * @return bool
     */
    public function logHostDowntimeDelete(string $hostUuid, array $downtime, bool $includeServices, int $deletedServiceDowntimes): bool {
        try {
            return $this->saveHostEvent(EventlogTypes::HOST_DOWNTIME_DELETE, $hostUuid, [
                // Statusengine command, finds the downtime by host, start, end and comment
                'command'                   => 'delete_downtime',
                'internal_downtime_id'      => (int)($downtime['internalDowntimeId'] ?? 0),
                // Author of the deleted downtime (free text), not the user who deleted it
                'downtime_author'           => (string)($downtime['authorName'] ?? ''),
                'comment'                   => (string)($downtime['commentData'] ?? ''),
                'start'                     => (int)($downtime['scheduledStartTime'] ?? 0),
                'end'                       => (int)($downtime['scheduledEndTime'] ?? 0),
                'include_services'          => $includeServices,
                'deleted_service_downtimes' => $deletedServiceDowntimes,
            ]);
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for host %s: %s', EventlogTypes::HOST_DOWNTIME_DELETE, $hostUuid, $e->getMessage()));
            return false;
        }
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
        try {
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
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not log %s for service %s: %s', EventlogTypes::SERVICE_DOWNTIME_DELETE, $serviceUuid, $e->getMessage()));
            return false;
        }
    }

    /**
     * @param string $hostUuid
     * @return int|null 0 = Up, 1 = Down, 2 = Unreachable, null if the host has no status (yet)
     */
    private function getCurrentHostState(string $hostUuid): ?int {
        try {
            $DbBackend = new DbBackend();
            $HoststatusFields = new HoststatusFields($DbBackend);
            $HoststatusFields->currentState();
            $hoststatus = $DbBackend->getHoststatusTable()->byUuid($hostUuid, $HoststatusFields);
            if (isset($hoststatus['Hoststatus']['current_state'])) {
                return (int)$hoststatus['Hoststatus']['current_state'];
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not read status of host %s: %s', $hostUuid, $e->getMessage()));
        }
        return null;
    }

    /**
     * @param string $hostUuid
     * @return bool|null Current notification state of the host, null if the host has no status (yet)
     */
    private function getHostNotificationsEnabled(string $hostUuid): ?bool {
        try {
            $DbBackend = new DbBackend();
            $HoststatusFields = new HoststatusFields($DbBackend);
            $HoststatusFields->notificationsEnabled();
            $hoststatus = $DbBackend->getHoststatusTable()->byUuid($hostUuid, $HoststatusFields);
            if (isset($hoststatus['Hoststatus']['notifications_enabled'])) {
                return (bool)$hoststatus['Hoststatus']['notifications_enabled'];
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not read status of host %s: %s', $hostUuid, $e->getMessage()));
        }
        return null;
    }

    /**
     * @param string $hostUuid
     * @return bool|null Current flap detection state of the host, null if the host has no status (yet)
     */
    private function getHostFlapDetectionEnabled(string $hostUuid): ?bool {
        try {
            $DbBackend = new DbBackend();
            $HoststatusFields = new HoststatusFields($DbBackend);
            $HoststatusFields->flapDetectionEnabled();
            $hoststatus = $DbBackend->getHoststatusTable()->byUuid($hostUuid, $HoststatusFields);
            if (isset($hoststatus['Hoststatus']['flap_detection_enabled'])) {
                return (bool)$hoststatus['Hoststatus']['flap_detection_enabled'];
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not read status of host %s: %s', $hostUuid, $e->getMessage()));
        }
        return null;
    }

    /**
     * @param string $serviceUuid
     * @return bool|null Current flap detection state of the service, null if the service has no status (yet)
     */
    private function getServiceFlapDetectionEnabled(string $serviceUuid): ?bool {
        try {
            $DbBackend = new DbBackend();
            $ServicestatusFields = new ServicestatusFields($DbBackend);
            $ServicestatusFields->flapDetectionEnabled();
            $servicestatus = $DbBackend->getServicestatusTable()->byUuid($serviceUuid, $ServicestatusFields);
            if (isset($servicestatus['Servicestatus']['flap_detection_enabled'])) {
                return (bool)$servicestatus['Servicestatus']['flap_detection_enabled'];
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not read status of service %s: %s', $serviceUuid, $e->getMessage()));
        }
        return null;
    }

    /**
     * @param string $serviceUuid
     * @return bool|null Current notification state of the service, null if the service has no status (yet)
     */
    private function getServiceNotificationsEnabled(string $serviceUuid): ?bool {
        try {
            $DbBackend = new DbBackend();
            $ServicestatusFields = new ServicestatusFields($DbBackend);
            $ServicestatusFields->notificationsEnabled();
            $servicestatus = $DbBackend->getServicestatusTable()->byUuid($serviceUuid, $ServicestatusFields);
            if (isset($servicestatus['Servicestatus']['notifications_enabled'])) {
                return (bool)$servicestatus['Servicestatus']['notifications_enabled'];
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not read status of service %s: %s', $serviceUuid, $e->getMessage()));
        }
        return null;
    }

    /**
     * @param string $serviceUuid
     * @return int|null 0 = Ok, 1 = Warning, 2 = Critical, 3 = Unknown, null if the service has no status (yet)
     */
    private function getCurrentServiceState(string $serviceUuid): ?int {
        try {
            $DbBackend = new DbBackend();
            $ServicestatusFields = new ServicestatusFields($DbBackend);
            $ServicestatusFields->currentState();
            $servicestatus = $DbBackend->getServicestatusTable()->byUuid($serviceUuid, $ServicestatusFields);
            if (isset($servicestatus['Servicestatus']['current_state'])) {
                return (int)$servicestatus['Servicestatus']['current_state'];
            }
        } catch (\Throwable $e) {
            Log::error(sprintf('ExternalCommandEventlogger: Could not read status of service %s: %s', $serviceUuid, $e->getMessage()));
        }
        return null;
    }

    /**
     * Saves an event for a host group. Name is the host group name,
     * the container is the one the host group belongs to (parent of the host group's container).
     *
     * @param string $type
     * @param int $hostgroupId
     * @param array $data
     * @return bool
     */
    private function saveHostgroupEvent(string $type, int $hostgroupId, array $data): bool {
        /** @var HostgroupsTable $HostgroupsTable */
        $HostgroupsTable = TableRegistry::getTableLocator()->get('Hostgroups');
        $hostgroup = $HostgroupsTable->getHostgroupById($hostgroupId);
        $container = $hostgroup->get('container');

        $data = array_merge([
            'source'         => $this->source,
            'hostgroup_uuid' => $hostgroup->get('uuid'),
        ], $data);

        return $this->save($type, 'Hostgroup', $hostgroupId, (string)$container->get('name'), $data, [(int)$container->get('parent_id')]);
    }

    /**
     * Saves an event for a container. Name is the container name, the container is the container itself.
     *
     * @param string $type
     * @param int $containerId
     * @param array $data
     * @return bool
     */
    private function saveContainerEvent(string $type, int $containerId, array $data): bool {
        /** @var ContainersTable $ContainersTable */
        $ContainersTable = TableRegistry::getTableLocator()->get('Containers');
        $container = $ContainersTable->get($containerId);

        $data = array_merge([
            'source' => $this->source,
        ], $data);

        return $this->save($type, 'Container', $containerId, (string)$container->get('name'), $data, [$containerId]);
    }

    /**
     * Saves an event for a satellite (DistributeModule). Name is the satellite name,
     * the container is the container of the satellite.
     *
     * @param string $type
     * @param int $satelliteId
     * @param array $data
     * @return bool
     */
    private function saveSatelliteEvent(string $type, int $satelliteId, array $data): bool {
        if (!Plugin::isLoaded('DistributeModule')) {
            return false;
        }

        $SatellitesTable = TableRegistry::getTableLocator()->get('DistributeModule.Satellites');
        $satellite = $SatellitesTable->get($satelliteId);

        $data = array_merge([
            'source' => $this->source,
        ], $data);

        return $this->save($type, 'Satellite', $satelliteId, (string)$satellite->get('name'), $data, [(int)$satellite->get('container_id')]);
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
                'Hosts.satellite_id',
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
            'source'       => $this->source,
            'host_uuid'    => $host->uuid,
            'service_uuid' => $service->uuid,
            'satellite_id' => (int)$host->satellite_id,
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
                'Hosts.satellite_id',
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
            'source'       => $this->source,
            'host_uuid'    => $host->uuid,
            'satellite_id' => (int)$host->satellite_id,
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
            $this->userId,
            $this->userName !== '' ? $this->userName : null,
            $this->userEmail
        );
    }
}
