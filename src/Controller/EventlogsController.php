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

// 2.
//	If you purchased an openITCOCKPIT Enterprise Edition you can use this file
//	under the terms of the openITCOCKPIT Enterprise Edition license agreement.
//	License agreement and license key will be shipped with the order
//	confirmation.

declare(strict_types=1);

namespace App\Controller;

use App\itnovum\openITCOCKPIT\Eventlog\EventlogTypes;
use App\itnovum\openITCOCKPIT\Filter\EventlogsFilter;
use App\Model\Entity\Host;
use App\Model\Entity\Service;
use App\Model\Table\EventlogsTable;
use App\Model\Table\HostsTable;
use App\Model\Table\ServicesTable;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\Http\Exception\NotFoundException;
use Cake\ORM\TableRegistry;
use itnovum\openITCOCKPIT\Core\ValueObjects\User;
use itnovum\openITCOCKPIT\Database\PaginateOMat;

class EventlogsController extends AppController {

    public function index() {
        if (!$this->isApiRequest()) {
            throw new \Cake\Http\Exception\MethodNotAllowedException();
        }

        /** @var EventlogsTable $EventlogsTable */
        $EventlogsTable = TableRegistry::getTableLocator()->get('Eventlogs');

        $User = new User($this->getUser());
        $UserTime = $User->getUserTime();

        $EventlogsFilter = new EventlogsFilter($this->request, $UserTime);
        $PaginateOMat = new PaginateOMat($this, $this->isScrollRequest(), $EventlogsFilter->getPage());
        $MY_RIGHTS = $this->MY_RIGHTS;
        if ($this->hasRootPrivileges === true) {
            $MY_RIGHTS = [];
        }

        $logTypes = $this->getRequestedLogTypes();
        $all_events = $EventlogsTable->getEventlogIndex($EventlogsFilter, EventlogTypes::getTypes(), $PaginateOMat, $MY_RIGHTS, false);

        foreach ($all_events as $index => $event) {
            $changeTimestamp = $event['created']->getTimestamp();
            $all_events[$index]['time'] = $UserTime->format($changeTimestamp);
            $all_events[$index]['recordExists'] = $EventlogsTable->recordExists($event['model'], $event['object_id']);
            $all_events[$index]['user_exists'] = (bool)$event['user_exists'];
            $all_events[$index]['allow_edit'] = $this->isEventlogObjectEditable($event);
            $dataJson = json_decode($all_events[$index]['data'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $all_events[$index]['data'] = $dataJson;
            }
        }

        $typeTranslations = $this->getTypeTranslations();
        $typeIconClasses = $this->getTypeIconClasses();

        $this->set('all_events', $all_events);
        $this->set('logTypes', $logTypes);
        $this->set('typeTranslations', $typeTranslations);
        $this->set('typeIconClasses', $typeIconClasses);
        // For the type filter, grouped by category
        $this->set('typeCategories', EventlogTypes::getCategories());
        $this->set('categoryTranslations', EventlogTypes::getCategoryTranslations());
        $this->set('objectTypes', EventlogTypes::getObjectTypeTranslations());
        $this->viewBuilder()->setOption('serialize', ['all_events', 'logTypes', 'typeTranslations', 'typeIconClasses', 'typeCategories', 'categoryTranslations', 'objectTypes']);
    }

    /**
     * @param int|null $id
     * @return void
     */
    public function host($id = null) {
        if (!$this->isAngularJsRequest()) {
            throw new MethodNotAllowedException();
        }

        $session = $this->request->getSession();
        $session->close();

        /** @var HostsTable $HostsTable */
        $HostsTable = TableRegistry::getTableLocator()->get('Hosts');

        if (!$HostsTable->existsById($id)) {
            throw new NotFoundException(__('Invalid host'));
        }

        /** @var Host $host */
        $host = $HostsTable->getHostByIdForPermissionCheck($id);
        if (!$this->allowedByContainerId($host->getContainerIds(), false)) {
            $this->render403();
            return;
        }

        $this->setObjectEventlog('Host', (int)$host->get('id'));
    }

    /**
     * @param int|null $id
     * @return void
     */
    public function service($id = null) {
        if (!$this->isAngularJsRequest()) {
            throw new MethodNotAllowedException();
        }

        $session = $this->request->getSession();
        $session->close();

        /** @var ServicesTable $ServicesTable */
        $ServicesTable = TableRegistry::getTableLocator()->get('Services');

        if (!$ServicesTable->existsById($id)) {
            throw new NotFoundException(__('Invalid service'));
        }

        /** @var Service $service */
        $service = $ServicesTable->getServiceByIdForPermissionsCheck($id);
        if (!$this->allowedByContainerId($service->getContainerIds(), false)) {
            $this->render403();
            return;
        }

        $this->setObjectEventlog('Service', (int)$service->get('id'));
    }

    /**
     * @param string $model Eventlogs.model (Host or Service)
     * @param int $objectId
     * @return void
     */
    private function setObjectEventlog(string $model, int $objectId): void {
        /** @var EventlogsTable $EventlogsTable */
        $EventlogsTable = TableRegistry::getTableLocator()->get('Eventlogs');

        $User = new User($this->getUser());
        $UserTime = $User->getUserTime();

        $EventlogsFilter = new EventlogsFilter($this->request, $UserTime);
        $PaginateOMat = new PaginateOMat($this, $this->isScrollRequest(), $EventlogsFilter->getPage());
        $MY_RIGHTS = $this->MY_RIGHTS;
        if ($this->hasRootPrivileges === true) {
            $MY_RIGHTS = [];
        }

        $all_events = $EventlogsTable->getEventlogIndex($EventlogsFilter, EventlogTypes::getTypes($model), $PaginateOMat, $MY_RIGHTS, false, [
            'Eventlogs.model'     => $model,
            'Eventlogs.object_id' => $objectId
        ]);

        foreach ($all_events as $index => $event) {
            $all_events[$index]['time'] = $UserTime->format($event['created']->getTimestamp());
            $all_events[$index]['user_exists'] = (bool)$event['user_exists'];
            $dataJson = json_decode($all_events[$index]['data'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $all_events[$index]['data'] = $dataJson;
            }
        }

        $this->set('all_events', $all_events);
        $this->set('typeTranslations', $this->getTypeTranslations());
        $this->set('typeIconClasses', $this->getTypeIconClasses());
        // For the type filter: only the types of the object type, grouped by category
        $this->set('typeCategories', EventlogTypes::getCategories($model));
        $this->set('categoryTranslations', EventlogTypes::getCategoryTranslations());

        $toJson = ['all_events', 'typeTranslations', 'typeIconClasses', 'typeCategories', 'categoryTranslations', 'paging'];
        if ($this->isScrollRequest()) {
            $toJson = ['all_events', 'typeTranslations', 'typeIconClasses', 'typeCategories', 'categoryTranslations', 'scroll'];
        }
        $this->viewBuilder()->setOption('serialize', $toJson);
    }

    /**
     * @param array $event
     * @return bool
     */
    private function isEventlogObjectEditable(array $event): bool {
        if ($this->hasRootPrivileges === true) {
            return true;
        }

        $containerIds = array_map(function ($container) {
            return (int)$container['id'];
        }, $event['containers'] ?? []);

        if (empty($containerIds)) {
            return false;
        }

        // Read rights on all containers and write rights on at least one, like UsersController::edit()
        foreach ($containerIds as $containerId) {
            if (!isset($this->MY_RIGHTS_LEVEL[$containerId])) {
                return false;
            }
        }
        return !empty(array_intersect($containerIds, $this->getWriteContainers()));
    }

    /**
     * USED BY THE NEW ANGULAR FRONTEND !!
     * @return void
     */
    public function listToPdf() {

        /** @var EventlogsTable $EventlogsTable */
        $EventlogsTable = TableRegistry::getTableLocator()->get('Eventlogs');

        $EventlogsFilter = new EventlogsFilter($this->request);

        $MY_RIGHTS = $this->MY_RIGHTS;
        if ($this->hasRootPrivileges === true) {
            $MY_RIGHTS = [];
        }

        // All known event types as base, filter[Eventlogs.type] (EventlogsFilter) narrows it down to the selection
        $all_events = $EventlogsTable->getEventlogIndex($EventlogsFilter, EventlogTypes::getTypes(), null, $MY_RIGHTS, false);

        $User = new User($this->getUser());
        $UserTime = $User->getUserTime();

        foreach ($all_events as $index => $event) {
            $changeTimestamp = $event['created']->getTimestamp();
            $all_events[$index]['time'] = $UserTime->format($changeTimestamp);
            $all_events[$index]['recordExists'] = $EventlogsTable->recordExists($event['model'], $event['object_id']);
            $all_events[$index]['user_exists'] = (bool)$event['user_exists'];
            $dataJson = json_decode($all_events[$index]['data'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $all_events[$index]['data'] = $dataJson;
            }
        }

        $typeTranslations = $this->getTypeTranslations();
        $typeIconClasses = $this->getTypeIconClasses();

        $this->set('all_events', $all_events);
        $this->set('typeTranslations', $typeTranslations);
        $this->set('typeIconClasses', $typeIconClasses);

        $this->viewBuilder()->setOption(
            'pdfConfig',
            [
                'download' => true,
                'filename' => __('Eventlogs_') . date('dmY_his') . '.pdf',
            ]
        );
    }

    public function listToCsv() {

        /** @var EventlogsTable $EventlogsTable */
        $EventlogsTable = TableRegistry::getTableLocator()->get('Eventlogs');

        $EventlogsFilter = new EventlogsFilter($this->request);

        $MY_RIGHTS = $this->MY_RIGHTS;
        if ($this->hasRootPrivileges === true) {
            $MY_RIGHTS = [];
        }

        // All known event types as base, filter[Eventlogs.type] (EventlogsFilter) narrows it down to the selection
        $events = $EventlogsTable->getEventlogIndex($EventlogsFilter, EventlogTypes::getTypes(), null, $MY_RIGHTS, false);

        $User = new User($this->getUser());
        $UserTime = $User->getUserTime();

        $typeTranslations = $this->getTypeTranslations();

        $all_events = [];

        foreach ($events as $index => $event) {
            $changeTimestamp = $event['created']->getTimestamp();
            $events[$index]['time'] = $UserTime->format($changeTimestamp);
            $dataJson = json_decode($event['data'], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $events[$index]['data'] = $dataJson;
            }

            // ITC-3897: Same columns as the index and the PDF. User = who triggered the event, empty if the user got deleted
            $all_events[$index] = [
                $typeTranslations[$event['type']],
                $event['name'],
                $event['user_name'],
                $event['user_email'],
                $events[$index]['time'],
            ];
        }

        $header = [
            'event_type',
            'object_name',
            'user_name',
            'user_email',
            'time',
        ];

        $this->set('data', $all_events);

        $filename = __('Eventlogs_') . date('dmY_his') . '.csv';
        $this->setResponse($this->getResponse()->withDownload($filename));
        $this->viewBuilder()
            ->setClassName('CsvView.Csv')
            ->setOptions([
                'delimiter' => ';', // Excel prefers ; over ,
                'bom'       => true, // Fix UTF-8 umlauts in Excel
                'serialize' => 'data',
                'header'    => $header,
            ]);
    }

    /**
     * Selected event types (filter[Eventlogs.type][]), nothing selected = all event types.
     * Only returned as logTypes by index() (API response as before). Filtering is done by EventlogsFilter::indexFilter().
     *
     * @return string[]
     */
    private function getRequestedLogTypes(): array {
        $filter = $this->request->getQuery('filter', []);
        $logTypes = is_array($filter) ? ($filter['Eventlogs.type'] ?? []) : [];
        if (!is_array($logTypes)) {
            $logTypes = [$logTypes];
        }

        if (empty($logTypes)) {
            return EventlogTypes::getTypes();
        }

        return array_values(array_map('strval', $logTypes));
    }

    private function getTypeTranslations() {
        return EventlogTypes::getTranslations();
    }

    private function getTypeIconClasses() {
        return EventlogTypes::getIconClasses();
    }

}
