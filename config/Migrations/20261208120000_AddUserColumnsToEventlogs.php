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
 * Adds the user who triggered an event (user_id) plus a snapshot of the user's name and email
 * to the eventlogs table, so that events can be filtered by user even if the user got deleted later.
 *
 * Existing user events (login, user_delete, user_password_change) get migrated:
 *  user_id = object_id, user_name = name, user_email = data.user_email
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
                ->addColumn('user_name', 'string', [
                    'default' => null,
                    'limit'   => 255,
                    'null'    => true,
                    'after'   => 'user_id',
                ])
                ->addColumn('user_email', 'string', [
                    'default' => null,
                    'limit'   => 255,
                    'null'    => true,
                    'after'   => 'user_name',
                ])
                ->addIndex(['user_id'])
                ->addIndex(['user_name'])
                ->addIndex(['user_email'])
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
                ->removeIndex(['user_name'])
                ->removeIndex(['user_email'])
                ->removeIndex(['type', 'created'])
                ->removeIndex(['model', 'object_id'])
                ->removeColumn('user_id')
                ->removeColumn('user_name')
                ->removeColumn('user_email')
                ->update();
        }
    }

    /**
     * For the existing user events the affected user is also the user of the event.
     * The email is read via json_decode, so this does not depend on the JSON functions of MySQL / MariaDB.
     */
    private function migrateExistingUserEvents(): void {
        $rows = $this->getQueryBuilder('select')
            ->select(['id', 'object_id', 'name', 'data'])
            ->from('eventlogs')
            ->where([
                'type IN'    => self::USER_EVENT_TYPES,
                'user_id IS' => null,
            ])
            ->execute()
            ->fetchAll('assoc');

        foreach ($rows as $row) {
            $email = null;
            $data = json_decode((string)$row['data'], true);
            if (is_array($data) && !empty($data['user_email']) && is_string($data['user_email'])) {
                $email = mb_substr($data['user_email'], 0, 255);
            }

            $this->getUpdateBuilder()
                ->update('eventlogs')
                ->set([
                    'user_id'    => (int)$row['object_id'],
                    'user_name'  => mb_substr((string)$row['name'], 0, 255),
                    'user_email' => $email,
                ])
                ->where(['id' => $row['id']])
                ->execute();
        }
    }
}
