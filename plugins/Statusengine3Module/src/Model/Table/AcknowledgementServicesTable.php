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

use App\Lib\Interfaces\AcknowledgementServicesTableInterface;
use App\Lib\Traits\PaginationAndScrollIndexTrait;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use itnovum\openITCOCKPIT\Core\AcknowledgedServiceConditions;
use itnovum\openITCOCKPIT\Database\PaginateOMat;
use Statusengine3Module\Model\Entity\AcknowledgementService;

/**
 * AcknowledgementServicesTable Model
 *
 * @method AcknowledgementService newEmptyEntity()
 * @method AcknowledgementService newEntity(array $data, array $options = [])
 * @method AcknowledgementService[] newEntities(array $data, array $options = [])
 * @method AcknowledgementService get($primaryKey, $options = [])
 * @method AcknowledgementService findOrCreate($search, ?callable $callback = null, $options = [])
 * @method AcknowledgementService patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method AcknowledgementService[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method AcknowledgementService|false save(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method AcknowledgementService saveOrFail(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method AcknowledgementService[]|\Cake\Datasource\ResultSetInterface|false saveMany(iterable $entities, $options = [])
 * @method AcknowledgementService[]|\Cake\Datasource\ResultSetInterface saveManyOrFail(iterable $entities, $options = [])
 * @method AcknowledgementService[]|\Cake\Datasource\ResultSetInterface|false deleteMany(iterable $entities, $options = [])
 * @method AcknowledgementService[]|\Cake\Datasource\ResultSetInterface deleteManyOrFail(iterable $entities, $options = [])
 */
class AcknowledgementServicesTable extends Table implements AcknowledgementServicesTableInterface {

    /*****************************************************/
    /*                         !!!                       */
    /*           If you add a method to this table       */
    /*   define it in the implemented interface first!   */
    /*                         !!!                       */
    /*****************************************************/

    use PaginationAndScrollIndexTrait;

    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void {
        parent::initialize($config);

        $this->setTable('statusengine_service_acknowledgements');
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
     * @param string $uuid
     * @return AcknowledgementService|null
     */
    public function byUuid($uuid) {
        return $this->byServiceUuid($uuid);
    }

    /**
     * @param null $uuid
     * @return array|AcknowledgementService|null
     */
    public function byServiceUuid($uuid = null) {
        $query = $this->find()
            ->where([
                'service_description' => $uuid
            ])
            ->orderBy([
                'entry_time' => 'DESC',
            ])
            ->first();

        return $query;
    }

    /**
     * @param AcknowledgedServiceConditions $AcknowledgedServiceConditions
     * @param PaginateOMat|null $PaginateOMat
     * @return array
     */
    public function getAcknowledgements(AcknowledgedServiceConditions $AcknowledgedServiceConditions, ?PaginateOMat $PaginateOMat = null) {
        $query = $this->find()
            ->where([
                'service_description' => $AcknowledgedServiceConditions->getServiceUuid(),
                'entry_time >'        => $AcknowledgedServiceConditions->getFrom(),
                'entry_time <'        => $AcknowledgedServiceConditions->getTo()
            ])
            ->orderBy($AcknowledgedServiceConditions->getOrder());

        if ($AcknowledgedServiceConditions->hasConditions()) {
            $query->andWhere($AcknowledgedServiceConditions->getConditions());
        }

        if (!empty($AcknowledgedServiceConditions->getStates())) {
            $query->andWhere([
                'state IN' => $AcknowledgedServiceConditions->getStates()
            ]);
        }


        if ($PaginateOMat === null) {
            //Just execute query
            $result = $this->emptyArrayIfNull($query->toArray());
        } else {
            if ($PaginateOMat->useScroll()) {
                $result = $this->scrollCake4($query, $PaginateOMat->getHandler());
            } else {
                $result = $this->paginateCake4($query, $PaginateOMat->getHandler());
            }
        }

        return $result;
    }


    /**
     * @param $uuids
     * @return array
     */
    public function byUuids($uuids) {
        if (empty($uuids)) {
            return [];
        }

        if (!is_array($uuids)) {
            $uuids = [$uuids];
        }

        $query = $this->unhydratedFind()
            ->where([
                'service_description IN' => $uuids
            ])
            ->orderBy([
                'entry_time' => 'DESC',
            ])
            ->all();

        $acks = $query->toArray();
        $result = [];
        foreach ($acks as $ack) {
            if (!isset($result[$ack['service_description']])) {
                $result[$ack['service_description']] = $ack;
            }
        }

        return $result;
    }
}
