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
use App\Model\Table\EventlogsTable;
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

        $all_events = [];
        if (!empty($logTypes)) {
            $all_events = $EventlogsTable->getEventlogIndex($EventlogsFilter, $logTypes, $PaginateOMat, $MY_RIGHTS, false);
        }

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
        // ITC-3897: For the type filter, grouped by category
        $this->set('typeCategories', EventlogTypes::getCategories());
        $this->set('categoryTranslations', EventlogTypes::getCategoryTranslations());
        $this->set('objectTypes', EventlogTypes::getObjectTypeTranslations());
        $this->viewBuilder()->setOption('serialize', ['all_events', 'logTypes', 'typeTranslations', 'typeIconClasses', 'typeCategories', 'categoryTranslations', 'objectTypes']);
    }

    /**
     * ITC-3897
     * Whether the user may edit the object of the event, used for the link of the object name.
     * Hosts and services link to their browser, which only needs read rights. The user can see the event,
     * so they have read rights to at least one of the containers of the event.
     * Users link to users/edit, which needs write rights. This is checked against the containers of the event,
     * users/edit checks the current containers of the user again.
     *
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

        $logTypes = $this->getRequestedLogTypes();

        $all_events = [];
        if (!empty($logTypes)) {
            $all_events = $EventlogsTable->getEventlogIndex($EventlogsFilter, $logTypes, null, $MY_RIGHTS, false);
        }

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
        $this->set('logTypes', $logTypes);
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

        $logTypes = $this->getRequestedLogTypes();

        $events = [];
        if (!empty($logTypes)) {
            $events = $EventlogsTable->getEventlogIndex($EventlogsFilter, $logTypes, null, $MY_RIGHTS, false);
        }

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

            $all_events[$index] = [
                $typeTranslations[$event['type']],
                $event['name']
            ];

            if (in_array('login', $logTypes) || in_array('user_delete', $logTypes) || in_array('user_password_change', $logTypes)) {
                // Current email if the user still exists, otherwise the snapshot from the eventlogs table (ITC-3897)
                $all_events[$index][] = $event['user_email'];
            }
            $all_events[$index][] = $events[$index]['time'];

        }

        $header = [
            'event_type',
        ];

        if (in_array('login', $logTypes) || in_array('user_delete', $logTypes) || in_array('user_password_change', $logTypes)) {
            $header[] = 'name';
            $header[] = 'user_email';
        }

        $header[] = 'time';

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
     * ITC-3897: No type selected means all known event types
     *
     * @return string[]
     */
    /**
     * ITC-3897
     * Requested event types: types[] plus all types of categories[] (a whole category is sent as category
     * to keep the URL short). Unknown types and categories are ignored.
     * Nothing requested = all event types.
     *
     * @return string[]
     */
    private function getRequestedLogTypes(): array {
        $logTypes = $this->request->getQuery('types', []);
        if (!is_array($logTypes)) {
            $logTypes = [$logTypes];
        }
        $categories = $this->request->getQuery('categories', []);
        if (!is_array($categories)) {
            $categories = [$categories];
        }

        if (empty($logTypes) && empty($categories)) {
            return EventlogTypes::getTypes();
        }

        $logTypes = array_merge(
            array_values(array_filter(array_map('strval', $logTypes), [EventlogTypes::class, 'exists'])),
            EventlogTypes::getTypesByCategories(array_map('strval', $categories))
        );

        return array_values(array_unique($logTypes));
    }

    private function getTypeTranslations() {
        return EventlogTypes::getTranslations();
    }

    private function getTypeIconClasses() {
        return EventlogTypes::getIconClasses();
    }

}
