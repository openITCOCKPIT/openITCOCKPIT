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

namespace Statusengine3Module\Model\Table;

use App\Lib\Interfaces\ScheduleddowntimesHostsTableInterface;
use App\Model\Entity\Systemdowntime;
use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * StatusengineHostScheduleddowntimes Model
 *
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime newEmptyEntity()
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime newEntity(array $data, array $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime[] newEntities(array $data, array $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime get($primaryKey, $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime findOrCreate($search, ?callable $callback = null, $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime|false save(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime saveOrFail(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime[]|\Cake\Datasource\ResultSetInterface|false saveMany(iterable $entities, $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime[]|\Cake\Datasource\ResultSetInterface saveManyOrFail(iterable $entities, $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime[]|\Cake\Datasource\ResultSetInterface|false deleteMany(iterable $entities, $options = [])
 * @method \Statusengine3Module\Model\Entity\StatusengineHostScheduleddowntime[]|\Cake\Datasource\ResultSetInterface deleteManyOrFail(iterable $entities, $options = [])
 */
class StatusengineHostScheduleddowntimesTable extends Table implements ScheduleddowntimesHostsTableInterface {
    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void {
        parent::initialize($config);

        $this->setTable('statusengine_host_scheduleddowntimes');
        $this->setDisplayField('hostname');
        $this->setPrimaryKey(['hostname', 'node_name', 'scheduled_start_time', 'internal_downtime_id']);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator {
        //Readonly table
        return $validator;
    }

    /**
     * Returns a rules checker object that will be used for validating
     * application integrity.
     *
     * @param \Cake\ORM\RulesChecker $rules The rules object to be modified.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker {
        //Readonly table
        return $rules;
    }

    /**
     * @param Systemdowntime $systemdowntime
     * @return bool
     */
    public function checkIfRecurringDowntimeWasScheduled(Systemdowntime $systemdowntime): bool {
        return $this->exists([
            'comment_data'         => $systemdowntime->getRecurringDowntimeComment(), // AUTO[<id>]: <comment>
            'scheduled_start_time' => $systemdowntime->getScheduledStartTime()
        ]);
    }
}
