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

namespace App\Model\Entity;

use Cake\ORM\Entity;
use itnovum\openITCOCKPIT\Core\Views\UserTime;

/**
 * Systemdowntime Entity
 *
 * @property int $id
 * @property int|null $objecttype_id
 * @property int|null $object_id
 * @property int|null $downtimetype_id
 * @property string|null $weekdays
 * @property string|null $day_of_month
 * @property string $from_time
 * @property string|null $to_time
 * @property int $duration
 * @property string|null $comment
 * @property string|null $author
 * @property \Cake\I18n\DateTime $created
 * @property \Cake\I18n\DateTime $modified
 *
 * @property \App\Model\Entity\Object $object
 */
class Systemdowntime extends Entity {
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * Note that when '*' is set to true, this allows all unspecified fields to
     * be mass assigned. For security purposes, it is advised to set '*' to false
     * (or remove it), and explicitly make individual fields accessible as needed.
     *
     * @var array
     */
    protected array $_accessible = [
        'objecttype_id'   => true,
        'object_id'       => true,
        'downtimetype_id' => true,
        'weekdays'        => true,
        'day_of_month'    => true,
        'from_date'       => true,
        'from_time'       => true,
        'to_date'         => true,
        'to_time'         => true,
        'duration'        => true,
        'comment'         => true,
        'author'          => true,
        'created'         => true,
        'modified'        => true,
        'is_recursive'    => true
    ];

    /**
     * @return array
     */
    public function getWeekdays() {
        if ($this->weekdays === '' || $this->weekdays === null) {
            return [];
        }

        return explode(',', $this->weekdays);
    }

    /**
     * @return bool
     */
    public function hasWeekdays(): bool {
        return !empty($this->getWeekdays());
    }

    /**
     * @return array
     */
    public function getDayOfMonth() {
        if ($this->day_of_month === '' || $this->day_of_month === null) {
            return [];
        }

        return explode(',', $this->day_of_month);
    }

    /**
     * @return bool
     */
    public function hasDayOfMonth(): bool {
        return !empty($this->getDayOfMonth());
    }

    /**
     * @return false|int
     */
    public function getScheduledStartTime() {
        return strtotime($this->from_time);
    }

    /**
     * @return false|int
     */
    public function getScheduledEndTime() {
        return $this->getScheduledStartTime() + ($this->getDuration() * 60);
    }

    /**
     * @return int
     */
    public function getDuration() {
        return (int)$this->duration;
    }

    /**
     * @param int $timestamp
     * @return bool
     */
    public function isTimestampInThePast($timestamp = 0): bool {
        return $timestamp < time();
    }

    /**
     * @return int
     */
    public function getDowntimetypeId() {
        return (int)$this->downtimetype_id;
    }

    /**
     * @return string
     */
    public function getRecurringDowntimeComment() {
        return 'AUTO[' . $this->id . ']: ' . $this->comment;
    }

    /**
     * @param UserTime $UserTime
     * @return bool
     * @throws \Exception
     */
    public function shiftFromTime(UserTime $UserTime) {
        $offset = $UserTime->getUserTimeToServerOffset();

        $fromTime = strtotime($this->from_time);
        if ($fromTime === false) {
            return false;
        }

        $fromTime = $fromTime - $offset;

        $this->from_time = date('H:i', $fromTime);
        return true;
    }

    /**
     * I will return whether the Systemdowntime needs to be scheduled for today.
     * @return bool
     */
    public function isDueToday(): bool {
        $currentWeekday = date('N');
        $currentdayOfMonth = date('j');

        // Skip downtime if scheduled end time is in the past
        if ($this->isTimestampInThePast($this->getScheduledEndTime())) {
            return false;
        }

        //Example: Today is the 5 day of month and this is a monday
        if ($this->hasWeekdays() && $this->hasDayOfMonth()) {
            if (in_array($currentWeekday, $this->getWeekdays(), true) && in_array($currentdayOfMonth, $this->getDayOfMonth(), true)) {
                return true;
            }
        }

        //Example: today is monday
        if ($this->hasWeekdays() && !$this->hasDayOfMonth()) {
            if (in_array($currentWeekday, $this->getWeekdays(), true)) {
                return true;
            }
        }

        //Example: today the 6 or 10 or 30 day of the current month
        if ($this->hasDayOfMonth() && !$this->hasWeekdays()) {
            if (in_array($currentdayOfMonth, $this->getDayOfMonth(), true)) {
                return true;
            }
        }
        return false;
    }
}
