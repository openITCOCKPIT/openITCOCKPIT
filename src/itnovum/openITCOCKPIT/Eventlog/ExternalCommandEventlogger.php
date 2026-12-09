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
use Authentication\IdentityInterface;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;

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
