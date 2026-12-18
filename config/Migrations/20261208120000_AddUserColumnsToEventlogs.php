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

use Migrations\BaseMigration;

/**
 * ITC-3897
 * Adds the user who triggered an event (user_id) to the eventlogs table.
 * Name and email of the user are read from the users table when the event log is shown.
 *
 * Existing user events (login, user_delete, user_password_change) get migrated: user_id = object_id
 */
class AddUserColumnsToEventlogs extends BaseMigration {

    private const USER_EVENT_TYPES = ['login', 'user_delete', 'user_password_change'];

    public function up(): void {
        if (!$this->hasTable('eventlogs')) {
            return;
        }

        $table = $this->table('eventlogs');
        if (!$table->hasColumn('user_id')) {
            $table
                ->addColumn('user_id', 'integer', [
                    'default' => null,
                    'limit'   => 11,
                    'null'    => true,
                    'after'   => 'object_id',
                ])
                ->addIndex(['user_id'])
                ->addIndex(['type', 'created'])
                ->addIndex(['model', 'object_id'])
                ->update();
        }

        $this->migrateExistingUserEvents();
    }

    public function down(): void {
        if (!$this->hasTable('eventlogs')) {
            return;
        }

        $table = $this->table('eventlogs');
        if ($table->hasColumn('user_id')) {
            $table
                ->removeIndex(['user_id'])
                ->removeIndex(['type', 'created'])
                ->removeIndex(['model', 'object_id'])
                ->removeColumn('user_id')
                ->update();
        }
    }

    /**
     * For the existing user events the affected user is also the user of the event.
     */
    private function migrateExistingUserEvents(): void {
        $query = $this->getUpdateBuilder();
        $query
            ->update('eventlogs')
            ->set('user_id', $query->identifier('object_id'))
            ->where([
                'type IN'    => self::USER_EVENT_TYPES,
                'user_id IS' => null,
            ])
            ->execute();
    }
}
