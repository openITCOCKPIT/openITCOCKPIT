<?php

// SPDX-FileCopyrightText: 2021-2026 Avendis GmbH
//
// SPDX-License-Identifier: MIT

declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Class RemoveForeignkey
 */
class RemoveForeignkey extends BaseMigration {
    /**
     * @return void
     */
    public function up(): void {
        if ($this->hasTable('telegram_contacts_access_keys')) {
            $table = $this->table('telegram_contacts_access_keys');
            if ($table->hasForeignKey('contact_uuid')) {
                $table->dropForeignKey('contact_uuid')->save();
            }
        }
    }
}
