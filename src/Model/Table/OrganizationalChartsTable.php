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

use App\Lib\Traits\CustomValidationTrait;
use App\Lib\Traits\PaginationAndScrollIndexTrait;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Validation\Validator;
use itnovum\openITCOCKPIT\Database\PaginateOMat;
use itnovum\openITCOCKPIT\Filter\GenericFilter;


/**
 * OrganizationalCharts Model
 *
 * @property \App\Model\Table\OrganizationalChartNodesTable&\Cake\ORM\Association\HasMany $OrganizationalChartNodes
 *
 * @method \App\Model\Entity\OrganizationalChart newEmptyEntity()
 * @method \App\Model\Entity\OrganizationalChart newEntity(array $data, array $options = [])
 * @method \App\Model\Entity\OrganizationalChart[] newEntities(array $data, array $options = [])
 * @method \App\Model\Entity\OrganizationalChart get(mixed $primaryKey, array|string $finder = 'all', \Psr\SimpleCache\CacheInterface|string|null $cache = null, \Closure|string|null $cacheKey = null, mixed ...$args)
 * @method \App\Model\Entity\OrganizationalChart findOrCreate($search, ?callable $callback = null, $options = [])
 * @method \App\Model\Entity\OrganizationalChart patchEntity(\Cake\Datasource\EntityInterface $entity, array $data, array $options = [])
 * @method \App\Model\Entity\OrganizationalChart[] patchEntities(iterable $entities, array $data, array $options = [])
 * @method \App\Model\Entity\OrganizationalChart|false save(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \App\Model\Entity\OrganizationalChart saveOrFail(\Cake\Datasource\EntityInterface $entity, $options = [])
 * @method \App\Model\Entity\OrganizationalChart[]|\Cake\Datasource\ResultSetInterface|false saveMany(iterable $entities, $options = [])
 * @method \App\Model\Entity\OrganizationalChart[]|\Cake\Datasource\ResultSetInterface saveManyOrFail(iterable $entities, $options = [])
 * @method \App\Model\Entity\OrganizationalChart[]|\Cake\Datasource\ResultSetInterface|false deleteMany(iterable $entities, $options = [])
 * @method \App\Model\Entity\OrganizationalChart[]|\Cake\Datasource\ResultSetInterface deleteManyOrFail(iterable $entities, $options = [])
 *
 * @mixin \Cake\ORM\Behavior\TimestampBehavior
 */
class OrganizationalChartsTable extends Table {
    use PaginationAndScrollIndexTrait;
    use CustomValidationTrait;


    /**
     * Initialize method
     *
     * @param array $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void {
        parent::initialize($config);

        $this->setTable('organizational_charts');
        $this->setDisplayField('name');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');

        $this->hasMany('OrganizationalChartNodes', [
            'foreignKey'       => 'organizational_chart_id',
            'saveStrategy'     => 'replace',
            'cascadeCallbacks' => true,
        ])->setDependent(true);

        $this->hasMany('OrganizationalChartConnections', [
            'foreignKey'   => 'organizational_chart_id',
            'saveStrategy' => 'replace',
        ])->setDependent(true);
    }

    /**
     * Default validation rules.
     *
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator {
        $validator
            ->scalar('name')
            ->maxLength('name', 255)
            ->requirePresence('name', 'create')
            ->notEmptyString('name');

        $validator
            ->scalar('description')
            ->maxLength('description', 255)
            ->allowEmptyString('description');

        return $validator;
    }

    /**
     * @param GenericFilter $GenericFilter
     * @param PaginateOMat $PaginateOMat
     * @param array $MY_RIGHTS
     * @return array
     */
    public function getOrganizationalChartsIndex(GenericFilter $GenericFilter, PaginateOMat $PaginateOMat, array $MY_RIGHTS) {

        $query = $this->unhydratedFind('all')
            ->select([
                'OrganizationalCharts.id',
                'OrganizationalCharts.name',
                'OrganizationalCharts.description',
                'OrganizationalCharts.created',
                'OrganizationalCharts.modified',
            ])
            ->contain([
                'OrganizationalChartNodes' => function (SelectQuery $q) {
                    return $q->contain(['Containers'])
                        ->orderBy([
                            'Containers.name' => 'asc'
                        ]);
                }
            ]);
        if (!empty($MY_RIGHTS)) {
            $containerIds = implode(',', array_map('intval', $MY_RIGHTS));

            // Filter by container permissions without an aggregate + HAVING.
            // CakePHP eager-loads the OrganizationalChartNodes association by
            // wrapping this query in a derived table. MySQL rejects the
            // aggregate expression in the derived table's HAVING clause with
            // "Invalid use of group function" (error 1111), so the index
            // returned HTTP 500 for non-root users as soon as one
            // organizational chart existed.
            $query->where(
                '(NOT EXISTS (
                    SELECT 1
                    FROM `organizational_chart_nodes` ocs
                    WHERE ocs.organizational_chart_id = `OrganizationalCharts`.`id`
                ) OR EXISTS (
                    SELECT 1
                    FROM `organizational_chart_nodes` ocs
                    WHERE ocs.organizational_chart_id = `OrganizationalCharts`.`id`
                      AND ocs.container_id IN (' . $containerIds . ')
                ))'
            );
        }
        if (!empty($GenericFilter->genericFilters())) {
            $query->where($GenericFilter->genericFilters());
        }
        $query->orderBy($GenericFilter->getOrderForPaginator('OrganizationalCharts.name', 'asc'));

        if ($PaginateOMat === null) {
            //Just execute query
            $result = $query->toArray();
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
     * @param $id
     * @return bool
     */
    public function existsById($id): bool {
        return $this->exists(['OrganizationalCharts.id' => $id]);
    }

    /**
     * @param int $containerId
     * @param array $MY_RIGHTS
     * @param string $type
     * @return array
     */
    public function getOrganizationalChartsByContainerId(int $containerId, array $MY_RIGHTS = [], string $type = 'all'): array {
        $query = $this->unhydratedFind()
            ->innerJoinWith('OrganizationalChartNodes');
        /* if needed for details
        ->innerJoinWith('OrganizationalChartNodes', function (SelectQuery $q) use ($MY_RIGHTS) {
            return $q->contain([
                'OrganizationalChartInputConnections',
                'OrganizationalChartOutputConnections'
            ]);
        });
        */
        if (!empty($MY_RIGHTS)) {
            //$query->where(['OrganizationalChartNodes.container_id IN' => $MY_RIGHTS]);
            $query->where($query->expr(
                'EXISTS (
                    SELECT ocs.organizational_chart_id
                    FROM `organizational_chart_nodes` ocs
                    WHERE ocs.organizational_chart_id = `OrganizationalCharts`.`id`
                      AND ocs.container_id IN (' . implode(',', $MY_RIGHTS) . ')
                )'
            ));
        }

        $query->where(['OrganizationalChartNodes.container_id' => $containerId])
            ->groupBy(['OrganizationalCharts.id']);

        if ($type === 'list') {
            $return = [];
            foreach ($query->toArray() as $organizationalChart) {
                $return[$organizationalChart['id']] = $organizationalChart['name'];
            }
            return $return;
        }
        return $query->toArray();
    }


    /**
     * @param int $containerId
     * @param array $MY_RIGHTS
     * @param string $type
     * @return array
     */
    public function getOrganizationalChartById(int $organizationalChartId, array $MY_RIGHTS = []): array {
        $query = $this->unhydratedFind()
            ->leftJoinWith('OrganizationalChartNodes', function (SelectQuery $q) use ($MY_RIGHTS) {
                return $q->contain([
                    'Containers' => function (SelectQuery $q) use ($MY_RIGHTS) {
                        return $q->select([
                            'Containers.id',
                            'Containers.name',
                            'Containers.containertype_id'
                        ])->orderBy([
                            'Containers.name' => 'asc'
                        ]);
                    },
                    'Users'      => function (SelectQuery $q) {
                        return $q->select([
                            'Users.id',
                            'Users.lastname',
                            'Users.firstname',
                            'Users.email'
                        ]);
                    },

                ])->orderBy([
                    'Containers.name' => 'asc'
                ]);
            })->contain([
                'OrganizationalChartConnections'
            ]);
        if (!empty($MY_RIGHTS)) {
            $rightsList = implode(',', array_map('intval', $MY_RIGHTS));

            $query->where(function ($exp) use ($rightsList) {
                return $exp->or([
                    // Nodes exist and at least one matches the user's permissions
                    'EXISTS (
                SELECT 1 FROM `organizational_chart_nodes` ocs
                WHERE ocs.organizational_chart_id = `OrganizationalCharts`.`id`
                AND ocs.container_id IN (' . $rightsList . ')
            )',
                    // No nodes exist for this organizational chart at all
                    'NOT EXISTS (
                SELECT 1 FROM `organizational_chart_nodes` ocs_empty
                WHERE ocs_empty.organizational_chart_id = `OrganizationalCharts`.`id`
            )'
                ]);
            });
        }

        $query->where(['OrganizationalCharts.id' => $organizationalChartId])
            ->groupBy(['OrganizationalCharts.id']);

        return $query->firstOrFail();
    }

    public function getOrnanizationalChartForEdit(int $id): array {
        $query = $this->find()
            ->contain([
                'OrganizationalChartNodes' => [
                    'Users'
                ],
                'OrganizationalChartConnections'
            ])
            ->where([
                'OrganizationalCharts.id' => $id,
            ])
            ->firstOrFail();

        return $query->toArray();
    }

    /**
     * @param $selected
     * @param GenericFilter $GenericFilter
     * @param $MY_RIGHTS
     * @return array
     */
    public function getOrganizationalChartsForAngular($selected, GenericFilter $GenericFilter, $MY_RIGHTS = []) {
        if (!is_array($selected)) {
            $selected = [$selected];
        }
        $query = $this->find('list')
            ->limit(ITN_AJAX_LIMIT)
            ->select([
                'OrganizationalCharts.id',
                'OrganizationalCharts.name'
            ])->where(
                $GenericFilter->genericFilters()
            );
        if (!empty($MY_RIGHTS)) {
            $query->where($query->expr(
                'EXISTS (
                    SELECT ocs.organizational_chart_id
                    FROM `organizational_chart_nodes` ocs
                    WHERE ocs.organizational_chart_id = `OrganizationalCharts`.`id`
                      AND ocs.container_id IN (' . implode(',', $MY_RIGHTS) . ')
                )'
            ));
        }

        $selected = array_filter($selected);
        if (!empty($selected)) {
            $query->where([
                'OrganizationalCharts.id NOT IN' => $selected
            ]);
            if (!empty($MY_RIGHTS)) {
                $query->where($query->expr(
                    'EXISTS (
                    SELECT ocs.organizational_chart_id
                    FROM `organizational_chart_nodes` ocs
                    WHERE ocs.organizational_chart_id = `OrganizationalCharts`.`id`
                      AND ocs.container_id IN (' . implode(',', $MY_RIGHTS) . ')
                )'
                ));
            }
        }

        $query->orderBy(['OrganizationalCharts.name' => 'ASC']);
        $organizationalChartsWithLimit = $query->toArray();
        $selectedOrganizationalCharts = [];
        if (!empty($selected)) {
            $query = $this->find('list')
                ->select([
                    'OrganizationalCharts.id',
                    'OrganizationalCharts.name'
                ])
                ->where([
                    'OrganizationalCharts.id IN' => $selected
                ]);

            $query->orderBy(['OrganizationalCharts.name' => 'ASC']);

            $selectedOrganizationalCharts = $query->toArray();
        }

        $organizationalCharts = $organizationalChartsWithLimit + $selectedOrganizationalCharts;
        asort($organizationalCharts, SORT_FLAG_CASE | SORT_NATURAL);
        return $organizationalCharts;
    }

}
