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

namespace App\Model\Table;

use App\itnovum\openITCOCKPIT\Filter\EventlogsFilter;
use App\Lib\Traits\PaginationAndScrollIndexTrait;
use Cake\Database\Expression\QueryExpression;
use Cake\Log\Log;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\ORM\TableRegistry;
use Cake\Utility\Inflector;
use Cake\Validation\Validator;
use itnovum\openITCOCKPIT\Database\PaginateOMat;

/**
 * Eventlogs Model
 *
 * @property \App\Model\Table\EventlogsToContainersTable&\Cake\ORM\Association\HasMany $EventlogsToContainers
 *
 * @method \App\Model\Entity\Eventlog newEmptyEntity()
 * @method \App\Model\Entity\Eventlog newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\Eventlog[] newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\Eventlog get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\Eventlog findOrCreate($search, ?callable $callback = null, $options = [])
 * @method \App\Model\Entity\Eventlog patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\Eventlog[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\Eventlog|false save(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \App\Model\Entity\Eventlog saveOrFail(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \App\Model\Entity\Eventlog[]|\Cake\Datasource\ResultSetInterface|false saveMany(iterable $entities, $options = [])
 * @method \App\Model\Entity\Eventlog[]|\Cake\Datasource\ResultSetInterface saveManyOrFail(iterable $entities, $options = [])
 * @method \App\Model\Entity\Eventlog[]|\Cake\Datasource\ResultSetInterface|false deleteMany(iterable $entities, $options = [])
 * @method \App\Model\Entity\Eventlog[]|\Cake\Datasource\ResultSetInterface deleteManyOrFail(iterable $entities, $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class EventlogsTable extends Table {

    use PaginationAndScrollIndexTrait;

    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void {
        parent::initialize($config);

        $this->setTable('eventlogs');
        $this->setDisplayField('type');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->belongsToMany('Containers', [
            'joinTable' => 'eventlogs_to_containers'
        ]);

        // ITC-3897: user who triggered the event. No foreign key, the user may get deleted later.
        $this->belongsTo('Users', [
            'foreignKey' => 'user_id',
            'joinType'   => 'LEFT'
        ]);

    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator {
        $validator
            ->scalar('type')
            ->maxLength('type', 255)
            ->requirePresence('type', 'create')
            ->notEmptyString('type');

        $validator
            ->scalar('model')
            ->maxLength('model', 255)
            ->requirePresence('model', 'create')
            ->notEmptyString('model');

        // object_id = 0 is allowed for model = System (instance wide commands)
        $validator
            ->integer('object_id')
            ->requirePresence('object_id', 'create')
            ->notEmptyString('object_id');

        $validator
            ->integer('user_id')
            ->allowEmptyString('user_id');

        $validator
            ->scalar('user_name')
            ->maxLength('user_name', 255)
            ->allowEmptyString('user_name');

        $validator
            ->scalar('user_email')
            ->maxLength('user_email', 255)
            ->allowEmptyString('user_email');

        $validator
            ->scalar('name')
            ->maxLength('name', 255)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');

        $validator
            ->scalar('data')
            ->requirePresence('data', 'create')
            ->notEmptyString('data');

        return $validator;
    }

    /**
     * @param EventlogsFilter $EventlogsFilter
     * @param array $logTypes
     * @param PaginateOMat|null $PaginateOMat
     * @param array $MY_RIGHTS
     * @param bool $enableHydration
     * @return array
     */
    public function getEventlogIndex(EventlogsFilter $EventlogsFilter, $logTypes, $PaginateOMat = null, $MY_RIGHTS = [], $enableHydration = true) {

        if (!is_array($logTypes)) {
            $logTypes = [$logTypes];
        }

        $query = $this->find();

        $query = $query->select([
            'id',
            'model',
            'type',
            'object_id',
            'user_id',
            // For user events the object is the user itself, so show the current name if the user still exists
            'name'        => $query->expr('IF(Eventlogs.model = "User" AND Users.id IS NOT NULL, CONCAT(Users.firstname, " ", Users.lastname), Eventlogs.name)'),
            // User who triggered the event: current values if the user still exists, otherwise the snapshot
            'user_name'   => $query->expr('IF(Users.id IS NOT NULL, CONCAT(Users.firstname, " ", Users.lastname), Eventlogs.user_name)'),
            'user_email'  => $query->expr('IF(Users.id IS NOT NULL, Users.email, Eventlogs.user_email)'),
            'user_exists' => $query->expr('IF(Users.id IS NOT NULL, 1, 0)'),
            'data',
            'created'
        ])->contain(['Containers', 'Users']);

        if (!empty($logTypes)) {
            $query->where(['Eventlogs.type IN' => $logTypes]);
        }

        $query->innerJoinWith('Containers', function (SelectQuery $q) use ($MY_RIGHTS) {
            if (!empty($MY_RIGHTS)) {
                return $q->where(['Containers.id IN' => $MY_RIGHTS]);
            }
            return $q;
        })
            ->enableHydration($enableHydration);

        $where = $EventlogsFilter->indexFilter();

        // ITC-3897: Filter on the current values (user still exists) and on the values stored with the event,
        // so events of deleted or renamed users are found as well. Plain WHERE instead of HAVING on the computed columns.
        $currentUserName = $query->func()->concat([
            'Users.firstname' => 'identifier',
            ' ',
            'Users.lastname'  => 'identifier'
        ]);

        // Object: name stored with the event. For user events the object is the user itself,
        // shown with the current name if the user still exists.
        if (isset($where['name LIKE'])) {
            $value = $where['name LIKE'];
            unset($where['name LIKE']);
            $query->where(function (QueryExpression $exp) use ($value, $currentUserName) {
                return $exp->or([
                    'Eventlogs.name LIKE' => $value,
                    $exp->and(['Eventlogs.model' => 'User'])->like($currentUserName, $value)
                ]);
            });
        }

        // User who triggered the event
        if (isset($where['user_name LIKE'])) {
            $value = $where['user_name LIKE'];
            unset($where['user_name LIKE']);
            $query->where(function (QueryExpression $exp) use ($value, $currentUserName) {
                return $exp->or([
                    'Eventlogs.user_name LIKE' => $value
                ])->like($currentUserName, $value);
            });
        }

        if (isset($where['user_email LIKE'])) {
            $value = $where['user_email LIKE'];
            unset($where['user_email LIKE']);
            $query->where(function (QueryExpression $exp) use ($value) {
                return $exp->or([
                    'Eventlogs.user_email LIKE' => $value,
                    'Users.email LIKE'          => $value
                ]);
            });
        }

        $where['Eventlogs.created >='] = date('Y-m-d H:i:s', $EventlogsFilter->getFrom());
        $where['Eventlogs.created <='] = date('Y-m-d H:i:s', $EventlogsFilter->getTo());

        $query->groupBy(['Eventlogs.id']);

        $query->where($where);
        $query->orderBy(
            array_merge(
                $EventlogsFilter->getOrderForPaginator('Eventlogs.id', 'desc'),
                ['Eventlogs.id' => 'desc']
            )
        );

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
     * @param string $modelName
     * @param int $objectId
     * @return bool
     */
    public function recordExists(string $modelName, $objectId) {
        if ($modelName === 'System') {
            // Instance wide commands have no object
            return true;
        }

        $tableName = Inflector::pluralize($modelName);

        /** @var Table $Table */
        $Table = TableRegistry::getTableLocator()->get($tableName);

        try {
            return $Table->exists(['id' => $objectId]);
        } catch (\Exception $e) {
            Log::error(sprintf('Eventlog: Table %s not found! in %s on line %s', $tableName, __FILE__, __LINE__));
            Log::error($e->getMessage());
        }
        return false;
    }

    /**
     * Saves record in eventlogs table
     *  Returns true for successful
     *
     * @param string $type
     * @param string $model
     * @param int $objectId 0 is allowed (model = System)
     * @param string $name Name of the object at the time of the event
     * @param string $data JSON
     * @param array|int $container_ids
     * @param int|null $userId User who triggered the event
     * @param string|null $userName Snapshot of the user's full name
     * @param string|null $userEmail Snapshot of the user's email
     * @return bool
     */
    public function saveNewEntity($type, $model, $objectId, $name, $data, $container_ids, ?int $userId = null, ?string $userName = null, ?string $userEmail = null) {

        if (!is_array($container_ids)) {
            $container_ids = [$container_ids];
        }

        if (!empty($type) && !empty($model) && is_numeric($objectId) && !empty($name) && !empty($data) && !empty($container_ids)) {

            $eventlog = $this->newEmptyEntity();
            $eventlog = $this->patchEntity($eventlog, [
                'type'       => $type,
                'model'      => $model,
                'object_id'  => (int)$objectId,
                'user_id'    => $userId,
                'user_name'  => $userName !== null ? mb_substr($userName, 0, 255) : null,
                'user_email' => $userEmail !== null ? mb_substr($userEmail, 0, 255) : null,
                'name'       => $name,
                'containers' => [
                    '_ids' => $container_ids
                ],
                'data'       => $data,
            ]);
            $this->save($eventlog);
            if ($eventlog->hasErrors()) {
                Log::error(sprintf(
                    'EventlogsTable: Could not save %s [%s]',
                    $type,
                    $eventlog->id
                ));
                Log::error(json_encode($eventlog->getErrors()));
                return false;
            }

        } else {
            Log::error(sprintf(
                'EventlogsTable: Could not save %s',
                $type
            ));
            return false;
        }

        return true;
    }

    /**
     * cerates a json for the data column of the eventlogs table for the login type
     *  Returns a json
     *
     * @param string $email
     * @return string
     */
    public function createDataJsonForUser(string $email): string {
        $data = [
            'user_email' => $email
        ];
        return json_encode($data);
    }
}
