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

namespace App\Command;

use App\itnovum\openITCOCKPIT\Monitoring\Naemon\ExternalCommands;
use App\itnovum\openITCOCKPIT\Supervisor\Supervisorctl;
use App\Lib\Interfaces\ScheduleddowntimesHostsTableInterface;
use App\Lib\Interfaces\ScheduleddowntimesServicesTableInterface;
use App\Model\Entity\Systemdowntime;
use App\Model\Table\ContainersTable;
use App\Model\Table\HostgroupsTable;
use App\Model\Table\HostsTable;
use App\Model\Table\ServicesTable;
use App\Model\Table\SystemdowntimesTable;
use App\Model\Table\SystemsettingsTable;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Plugin;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\TableRegistry;
use Cake\Utility\Hash;
use DistributeModule\Model\Table\SatellitesTable;
use itnovum\openITCOCKPIT\Core\DbBackend;
use itnovum\openITCOCKPIT\Core\Interfaces\CronjobInterface;
use Statusengine3Module\Model\Table\StatusengineHostScheduleddowntimesTable;
use Statusengine3Module\Model\Table\StatusengineServiceScheduleddowntimesTable;

/**
 * RecurringDowntimes command.
 */
class RecurringDowntimesCommand extends Command implements CronjobInterface {
    private ContainersTable $ContainersTable;
    private ServicesTable $ServicesTable;
    private HostgroupsTable $HostgroupsTable;
    private HostsTable $HostsTable;
    private SystemdowntimesTable $SystemdowntimesTable;
    private ExternalCommands $ExternalCommands;
    private ScheduleddowntimesHostsTableInterface $ScheduleddowntimesHostsTable;
    private ScheduleddowntimesServicesTableInterface $ScheduleddowntimesServicesTable;

    /**
     * Hook method for defining this command's option parser.
     *
     * @see https://book.cakephp.org/3.0/en/console-and-shells/commands.html#defining-arguments-and-options
     *
     * @param \Cake\Console\ConsoleOptionParser $parser The parser to be defined
     * @return \Cake\Console\ConsoleOptionParser The built parser.
     */
    public function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser {
        $parser = parent::buildOptionParser($parser);

        return $parser;
    }

    /**
     * Implement this method with your command's logic.
     *
     * @param \Cake\Console\Arguments $args The command arguments.
     * @param \Cake\Console\ConsoleIo $io The console io
     * @return null|void|int The exit code or null for success
     */
    public function execute(Arguments $args, ConsoleIo $io) {
        $io->setStyle('red', ['text' => 'red', 'blink' => false]);

        $DbBackend = new DbBackend();

        // Make sure Naemon / Nagios is running. Otherwise, we schedule downtimes
        // multiple times, because openITCOCKPIT adds them via the statusngin_cmd gearman queue.
        // The naemon status detection is taken from the SystemHealthCommand.php, as we know it is working with SELinux
        $isNagiosRunning = false;
        if (IS_CONTAINER) {
            // openITCOCKPIT is running inside a container like docker
            $Supervisorctl = new Supervisorctl();
            $isNagiosRunning = $Supervisorctl->isRunning('naemon');
        } else {
            // Normal installation of openITCOCKPIT via apt, dnf or git

            /** @var SystemsettingsTable $SystemsettingsTable */
            $SystemsettingsTable = TableRegistry::getTableLocator()->get('Systemsettings');
            $systemsetting = $SystemsettingsTable->findAsArrayCached();

            $errorRedirect = ' 2> /dev/null';
            exec($systemsetting['MONITORING']['MONITORING.STATUS'] . $errorRedirect, $output, $returncode);
            if ($returncode == 0) {
                $isNagiosRunning = true;
            }
        }

        if (!$isNagiosRunning) {
            $io->out('<red>Monitoring Engine is not running. Skipping scheduling of recurring downtimes.</red>');
            $io->hr();

            return 1;
        }

        try {
            $this->SystemdowntimesTable = TableRegistry::getTableLocator()->get('Systemdowntimes');
            $this->ContainersTable = TableRegistry::getTableLocator()->get('Containers');
            $this->HostsTable = TableRegistry::getTableLocator()->get('Hosts');
            $this->ServicesTable = TableRegistry::getTableLocator()->get('Services');
            $this->HostgroupsTable = TableRegistry::getTableLocator()->get('Hostgroups');
            $this->ScheduleddowntimesHostsTable = $DbBackend->getScheduleddowntimesHostsTable();
            $this->ScheduleddowntimesServicesTable = $DbBackend->getScheduleddowntimesServicesTable();

            $this->ExternalCommands = new ExternalCommands();

        } catch (\Exception $e) {
            $io->out('<red>' . $e->getMessage() . '</red>');
            $io->hr();

            return 1;
        }

        $io->out('Create recurring downtimes...', 0);

        $this->createMissingRecurringDowntimes();
        $io->success('   Ok');
        $io->hr();
    }

    public function createMissingRecurringDowntimes() {
        $systemdowntimes = $this->SystemdowntimesTable->getRecurringDowntimesForCronjob();

        foreach ($systemdowntimes as $systemdowntime) {
            if (!$systemdowntime->isDueToday()) {
                continue;
            }

            $this->scheduleDowntime($systemdowntime);
        }
    }

    /**
     * I Will check today's occurrence of the given $systemdowntime is already scheduled by searching
     * the scheduled downtimes of Statusengine. Service downtimes are looked up in the service table,
     * all other types (host, hostgroup, node, satellite) are set on hosts and therefore looked up in the host table.
     *
     * @param Systemdowntime $systemdowntime
     * @return bool
     * @see StatusengineHostScheduleddowntimesTable::checkIfRecurringDowntimeWasScheduled()
     * @see StatusengineServiceScheduleddowntimesTable::checkIfRecurringDowntimeWasScheduled()
     */
    private function isDowntimeScheduled(Systemdowntime $systemdowntime): bool {
        switch ((int)$systemdowntime->get('objecttype_id')) {
            case OBJECT_SERVICE:
                return $this->ScheduleddowntimesServicesTable->checkIfRecurringDowntimeWasScheduled($systemdowntime);
            case OBJECT_HOST:
            case OBJECT_NODE:
            case OBJECT_SATELLITE:
            case OBJECT_HOSTGROUP:
                return $this->ScheduleddowntimesHostsTable->checkIfRecurringDowntimeWasScheduled($systemdowntime);
            default:
                return false;
        }
    }

    /**
     * @param Systemdowntime $systemdowntime
     * @return void
     */
    private function scheduleDowntime(Systemdowntime $systemdowntime): void {
        if ($this->isDowntimeScheduled($systemdowntime)) {
            return;
        }
        switch ((int)$systemdowntime->get('objecttype_id')) {
            case OBJECT_HOST:
                $this->setHostDowntime($systemdowntime);
                return;

            case OBJECT_HOSTGROUP:
                $this->setHostgroupDowntime($systemdowntime);
                return;

            case OBJECT_SERVICE:
                $this->setServiceDowntime($systemdowntime);
                return;

            case OBJECT_NODE:
                $this->setNodeDowntime($systemdowntime);
                return;

            case OBJECT_SATELLITE:
                $this->setSatelliteDowntime($systemdowntime);
                return;
        }
    }

    /**
     * @param Systemdowntime $systemdowntime
     * @return void
     */
    private function setHostDowntime(Systemdowntime $systemdowntime): void {
        try {
            $host = $this->HostsTable->getHostByIdOrFail($systemdowntime->get('object_id'));
            $this->ExternalCommands->setHostDowntime([
                'hostUuid'     => $host->get('uuid'),
                'start'        => $systemdowntime->getScheduledStartTime(),
                'end'          => $systemdowntime->getScheduledEndTime(),
                'comment'      => $systemdowntime->getRecurringDowntimeComment(),
                'author'       => $systemdowntime->get('author'),
                'downtimetype' => $systemdowntime->getDowntimetypeId(),
                'satellite_id' => $host->get('satellite_id')
            ]);
        } catch (RecordNotFoundException $e) {
            // The object for recurring downtime was deleted, so we delete the downtime
            $this->SystemdowntimesTable->delete($systemdowntime);
        }
    }

    /**
     * @param Systemdowntime $systemdowntime
     * @return void
     */
    private function setHostgroupDowntime(Systemdowntime $systemdowntime): void {
        try {
            $hostgroupUuid = $this->HostgroupsTable->getHostgroupUuidById($systemdowntime->get('object_id'));
            $this->ExternalCommands->setHostgroupDowntime([
                'hostgroupUuid' => $hostgroupUuid,
                'start'         => $systemdowntime->getScheduledStartTime(),
                'end'           => $systemdowntime->getScheduledEndTime(),
                'comment'       => $systemdowntime->getRecurringDowntimeComment(),
                'author'        => $systemdowntime->get('author'),
                'downtimetype'  => $systemdowntime->getDowntimetypeId(),
            ]);
        } catch (RecordNotFoundException $e) {
            // The object for recurring downtime was deleted, so we delete the downtime
            $this->SystemdowntimesTable->delete($systemdowntime);
        }
    }

    /**
     * @param Systemdowntime $systemdowntime
     * @return void
     */
    private function setServiceDowntime(Systemdowntime $systemdowntime): void {
        try {
            $service = $this->ServicesTable->getServiceByIdForExternalCommand($systemdowntime->get('object_id'));
            $this->ExternalCommands->setServiceDowntime([
                'hostUuid'     => $service->get('host')->get('uuid'),
                'serviceUuid'  => $service->get('uuid'),
                'start'        => $systemdowntime->getScheduledStartTime(),
                'end'          => $systemdowntime->getScheduledEndTime(),
                'comment'      => $systemdowntime->getRecurringDowntimeComment(),
                'author'       => $systemdowntime->get('author'),
                'downtimetype' => $systemdowntime->getDowntimetypeId(),
                'satellite_id' => $service->get('host')->get('satellite_id')
            ]);
        } catch (RecordNotFoundException $e) {
            // The object for recurring downtime was deleted, so we delete the downtime
            $this->SystemdowntimesTable->delete($systemdowntime);
        }
    }

    /**
     * @param Systemdowntime $systemdowntime
     * @return void
     */
    private function setNodeDowntime(Systemdowntime $systemdowntime): void {
        if (!$this->ContainersTable->existsById($systemdowntime->get('object_id'))) {
            $this->SystemdowntimesTable->delete($systemdowntime);
            return;
        }

        $childrenContainers = [
            $systemdowntime->get('object_id')
        ];
        if ($systemdowntime->get('is_recursive') == 1) {
            //Recursive container lookup is enabled
            //Lookup all child containers the user has write permissions to to select the hosts and create
            //the downtimes

            if ($systemdowntime->get('object_id') == ROOT_CONTAINER) {
                $childrenContainers = $this->ContainersTable->resolveChildrenOfContainerIds(ROOT_CONTAINER, true);
            } else {
                $childrenContainers = $this->ContainersTable->resolveChildrenOfContainerIds($systemdowntime->get('object_id'));
                $childrenContainers = $this->ContainersTable->removeRootContainer($childrenContainers);
            }
        }


        $hosts = $this->HostsTable->getHostsByContainerId($childrenContainers, 'list', 'uuid');
        $hostUuids = array_keys($hosts);

        $this->ExternalCommands->setContainerDowntime([
            'hostUuids'    => $hostUuids,
            'start'        => $systemdowntime->getScheduledStartTime(),
            'end'          => $systemdowntime->getScheduledEndTime(),
            'comment'      => $systemdowntime->getRecurringDowntimeComment(),
            'author'       => $systemdowntime->get('author'),
            'downtimetype' => $systemdowntime->getDowntimetypeId()
        ]);
    }

    /**
     * @param Systemdowntime $systemdowntime
     * @return void
     */
    private function setSatelliteDowntime(Systemdowntime $systemdowntime): void {
        if (!Plugin::isLoaded('DistributeModule')) {
            return;
        }
        /** @var SatellitesTable $SatellitesTable */
        $SatellitesTable = TableRegistry::getTableLocator()->get('DistributeModule.Satellites');
        if (!$SatellitesTable->existsById($systemdowntime->get('object_id'))) {
            $this->SystemdowntimesTable->delete($systemdowntime);
            return;
        }
        try {
            $hosts = $this->HostsTable->getHostsBySatelliteId($systemdowntime->get('object_id'));
            $hostUuids = Hash::extract($hosts, '{n}[disabled=0].uuid');
            //satellite has same options as container downtimes

            $this->ExternalCommands->setContainerDowntime([
                'hostUuids'    => $hostUuids,
                'start'        => $systemdowntime->getScheduledStartTime(),
                'end'          => $systemdowntime->getScheduledEndTime(),
                'comment'      => $systemdowntime->getRecurringDowntimeComment(),
                'author'       => $systemdowntime->get('author'),
                'downtimetype' => $systemdowntime->getDowntimetypeId()
            ]);
        } catch (RecordNotFoundException $e) {
            // The object for recurring downtime was deleted, so we delete the downtime
            $this->SystemdowntimesTable->delete($systemdowntime);
        }
    }
}
