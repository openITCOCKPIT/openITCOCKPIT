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

namespace App\itnovum\openITCOCKPIT\Eventlog;

use Cake\Core\Plugin;

/**
 * ITC-3897
 * Central registry of all event log types.
 * Translation, icon, color and category of a type are defined here and nowhere else.
 */
class EventlogTypes {

    // Category: user
    public const LOGIN = 'login';
    public const USER_DELETE = 'user_delete';
    public const USER_PASSWORD_CHANGE = 'user_password_change';

    // Category: downtime
    public const HOST_DOWNTIME_CREATE = 'host_downtime_create';
    public const SERVICE_DOWNTIME_CREATE = 'service_downtime_create';
    public const HOST_DOWNTIME_DELETE = 'host_downtime_delete';
    public const SERVICE_DOWNTIME_DELETE = 'service_downtime_delete';
    public const HOSTGROUP_DOWNTIME_CREATE = 'hostgroup_downtime_create';
    public const CONTAINER_DOWNTIME_CREATE = 'container_downtime_create';
    public const HOST_RECURRING_DOWNTIME_CREATE = 'host_recurring_downtime_create';
    public const HOST_RECURRING_DOWNTIME_DELETE = 'host_recurring_downtime_delete';
    public const SERVICE_RECURRING_DOWNTIME_CREATE = 'service_recurring_downtime_create';
    public const SERVICE_RECURRING_DOWNTIME_DELETE = 'service_recurring_downtime_delete';
    public const HOSTGROUP_RECURRING_DOWNTIME_CREATE = 'hostgroup_recurring_downtime_create';
    public const HOSTGROUP_RECURRING_DOWNTIME_DELETE = 'hostgroup_recurring_downtime_delete';
    public const CONTAINER_RECURRING_DOWNTIME_CREATE = 'container_recurring_downtime_create';
    public const CONTAINER_RECURRING_DOWNTIME_DELETE = 'container_recurring_downtime_delete';
    // DistributeModule
    public const SATELLITE_DOWNTIME_CREATE = 'satellite_downtime_create';
    public const SATELLITE_RECURRING_DOWNTIME_CREATE = 'satellite_recurring_downtime_create';
    public const SATELLITE_RECURRING_DOWNTIME_DELETE = 'satellite_recurring_downtime_delete';

    // Category: acknowledgement
    public const HOST_ACK_CREATE = 'host_ack_create';
    public const HOST_ACK_DELETE = 'host_ack_delete';
    public const SERVICE_ACK_CREATE = 'service_ack_create';
    public const SERVICE_ACK_DELETE = 'service_ack_delete';

    // Category: notification
    public const HOST_NOTIFICATIONS_ENABLE = 'host_notifications_enable';
    public const HOST_NOTIFICATIONS_DISABLE = 'host_notifications_disable';
    public const SERVICE_NOTIFICATIONS_ENABLE = 'service_notifications_enable';
    public const SERVICE_NOTIFICATIONS_DISABLE = 'service_notifications_disable';
    public const HOST_CUSTOM_NOTIFICATION = 'host_custom_notification';
    public const SERVICE_CUSTOM_NOTIFICATION = 'service_custom_notification';

    // Category: check
    public const HOST_FLAPDETECTION_ENABLE = 'host_flapdetection_enable';
    public const HOST_FLAPDETECTION_DISABLE = 'host_flapdetection_disable';
    public const SERVICE_FLAPDETECTION_ENABLE = 'service_flapdetection_enable';
    public const SERVICE_FLAPDETECTION_DISABLE = 'service_flapdetection_disable';
    public const HOST_RESCHEDULE = 'host_reschedule';
    public const SERVICE_RESCHEDULE = 'service_reschedule';
    public const HOST_PASSIVE_RESULT = 'host_passive_result';
    public const SERVICE_PASSIVE_RESULT = 'service_passive_result';
    public const HOST_ACTIVE_CHECKS_ENABLE = 'host_active_checks_enable';
    public const HOST_ACTIVE_CHECKS_DISABLE = 'host_active_checks_disable';
    public const SERVICE_ACTIVE_CHECKS_ENABLE = 'service_active_checks_enable';
    public const SERVICE_ACTIVE_CHECKS_DISABLE = 'service_active_checks_disable';

    // Category: system (instance wide commands, model = System)
    public const SYSTEM_NOTIFICATIONS_ENABLE = 'system_notifications_enable';
    public const SYSTEM_NOTIFICATIONS_DISABLE = 'system_notifications_disable';
    public const SYSTEM_FLAPDETECTION_ENABLE = 'system_flapdetection_enable';
    public const SYSTEM_FLAPDETECTION_DISABLE = 'system_flapdetection_disable';
    public const SYSTEM_FRESHNESS_CHECKS_ENABLE = 'system_freshness_checks_enable';
    public const SYSTEM_FRESHNESS_CHECKS_DISABLE = 'system_freshness_checks_disable';

    public const CATEGORY_USER = 'user';
    public const CATEGORY_DOWNTIME = 'downtime';
    public const CATEGORY_ACKNOWLEDGEMENT = 'acknowledgement';
    public const CATEGORY_NOTIFICATION = 'notification';
    public const CATEGORY_CHECK = 'check';
    public const CATEGORY_SYSTEM = 'system';

    /**
     * @return array<string, array{translation: string, category: string, icon: string[], iconPdf: string, className: string}>
     */
    public static function getDefinitions(): array {
        return [
            self::LOGIN                => [
                'translation' => __('User Login'),
                'category'    => self::CATEGORY_USER,
                'icon'        => ['fas', 'door-open'],
                'iconPdf'     => 'fa fa-door-open',
                'className'   => 'text-success'
            ],
            self::USER_DELETE          => [
                'translation' => __('User Delete'),
                'category'    => self::CATEGORY_USER,
                'icon'        => ['fas', 'trash'],
                'iconPdf'     => 'fa fa-trash',
                'className'   => 'text-danger'
            ],
            self::USER_PASSWORD_CHANGE => [
                'translation' => __('User Password Change'),
                'category'    => self::CATEGORY_USER,
                'icon'        => ['fas', 'key'],
                'iconPdf'     => 'fa fa-key',
                'className'   => 'text-primary'
            ],
            self::HOST_DOWNTIME_CREATE => [
                'translation' => __('Host downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-primary'
            ],
            self::HOST_DOWNTIME_DELETE    => [
                'translation' => __('Host downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-danger'
            ],
            self::SERVICE_DOWNTIME_DELETE => [
                'translation' => __('Service downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-danger'
            ],
            self::SERVICE_DOWNTIME_CREATE => [
                'translation' => __('Service downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-primary'
            ],
            self::HOSTGROUP_DOWNTIME_CREATE => [
                'translation' => __('Host group downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-primary'
            ],
            self::CONTAINER_DOWNTIME_CREATE => [
                'translation' => __('Container downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-primary'
            ],
            self::HOST_RECURRING_DOWNTIME_CREATE => [
                'translation' => __('Recurring host downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-primary'
            ],
            self::HOST_RECURRING_DOWNTIME_DELETE => [
                'translation' => __('Recurring host downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-danger'
            ],
            self::SERVICE_RECURRING_DOWNTIME_CREATE => [
                'translation' => __('Recurring service downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-primary'
            ],
            self::SERVICE_RECURRING_DOWNTIME_DELETE => [
                'translation' => __('Recurring service downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-danger'
            ],
            self::HOSTGROUP_RECURRING_DOWNTIME_CREATE => [
                'translation' => __('Recurring host group downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-primary'
            ],
            self::HOSTGROUP_RECURRING_DOWNTIME_DELETE => [
                'translation' => __('Recurring host group downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-danger'
            ],
            self::CONTAINER_RECURRING_DOWNTIME_CREATE => [
                'translation' => __('Recurring container downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-primary'
            ],
            self::CONTAINER_RECURRING_DOWNTIME_DELETE => [
                'translation' => __('Recurring container downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-danger'
            ],
            self::SATELLITE_DOWNTIME_CREATE => [
                'translation' => __('Satellite downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-primary'
            ],
            self::SATELLITE_RECURRING_DOWNTIME_CREATE => [
                'translation' => __('Recurring satellite downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-primary'
            ],
            self::SATELLITE_RECURRING_DOWNTIME_DELETE => [
                'translation' => __('Recurring satellite downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'icon'        => ['fas', 'repeat'],
                'iconPdf'     => 'fa fa-repeat',
                'className'   => 'text-danger'
            ],
            self::HOST_ACK_CREATE         => [
                'translation' => __('Host acknowledged'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-primary'
            ],
            self::HOST_ACK_DELETE         => [
                'translation' => __('Host acknowledgement deleted'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-danger'
            ],
            self::SERVICE_ACK_CREATE      => [
                'translation' => __('Service acknowledged'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-primary'
            ],
            self::SERVICE_ACK_DELETE      => [
                'translation' => __('Service acknowledgement deleted'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-danger'
            ],
            self::HOST_NOTIFICATIONS_ENABLE  => [
                'translation' => __('Host notifications enabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-primary'
            ],
            self::HOST_NOTIFICATIONS_DISABLE => [
                'translation' => __('Host notifications disabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-danger'
            ],
            self::SERVICE_NOTIFICATIONS_ENABLE  => [
                'translation' => __('Service notifications enabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-primary'
            ],
            self::SERVICE_NOTIFICATIONS_DISABLE => [
                'translation' => __('Service notifications disabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-danger'
            ],
            self::HOST_CUSTOM_NOTIFICATION   => [
                'translation' => __('Custom host notification sent'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'icon'        => ['fas', 'paper-plane'],
                'iconPdf'     => 'fa fa-paper-plane',
                'className'   => 'text-primary'
            ],
            self::SERVICE_CUSTOM_NOTIFICATION => [
                'translation' => __('Custom service notification sent'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'icon'        => ['fas', 'paper-plane'],
                'iconPdf'     => 'fa fa-paper-plane',
                'className'   => 'text-primary'
            ],
            self::HOST_FLAPDETECTION_ENABLE  => [
                'translation' => __('Host flap detection enabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-primary'
            ],
            self::HOST_FLAPDETECTION_DISABLE => [
                'translation' => __('Host flap detection disabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-danger'
            ],
            self::HOST_RESCHEDULE            => [
                'translation' => __('Host check rescheduled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'refresh'],
                'iconPdf'     => 'fa fa-refresh',
                'className'   => 'text-primary'
            ],
            self::SERVICE_RESCHEDULE         => [
                'translation' => __('Service check rescheduled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'refresh'],
                'iconPdf'     => 'fa fa-refresh',
                'className'   => 'text-primary'
            ],
            self::HOST_PASSIVE_RESULT        => [
                'translation' => __('Passive host check result submitted'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'download'],
                'iconPdf'     => 'fa fa-download',
                'className'   => 'text-primary'
            ],
            self::SERVICE_PASSIVE_RESULT     => [
                'translation' => __('Passive service check result submitted'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'download'],
                'iconPdf'     => 'fa fa-download',
                'className'   => 'text-primary'
            ],
            self::SERVICE_FLAPDETECTION_ENABLE  => [
                'translation' => __('Service flap detection enabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-primary'
            ],
            self::SERVICE_FLAPDETECTION_DISABLE => [
                'translation' => __('Service flap detection disabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-danger'
            ],
            self::HOST_ACTIVE_CHECKS_ENABLE => [
                'translation' => __('Host active checks enabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-primary'
            ],
            self::HOST_ACTIVE_CHECKS_DISABLE => [
                'translation' => __('Host active checks disabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-danger'
            ],
            self::SERVICE_ACTIVE_CHECKS_ENABLE => [
                'translation' => __('Service active checks enabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-primary'
            ],
            self::SERVICE_ACTIVE_CHECKS_DISABLE => [
                'translation' => __('Service active checks disabled'),
                'category'    => self::CATEGORY_CHECK,
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-danger'
            ],
            self::SYSTEM_NOTIFICATIONS_ENABLE => [
                'translation' => __('Notifications enabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-primary'
            ],
            self::SYSTEM_NOTIFICATIONS_DISABLE => [
                'translation' => __('Notifications disabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-danger'
            ],
            self::SYSTEM_FLAPDETECTION_ENABLE => [
                'translation' => __('Flap detection enabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-primary'
            ],
            self::SYSTEM_FLAPDETECTION_DISABLE => [
                'translation' => __('Flap detection disabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-danger'
            ],
            self::SYSTEM_FRESHNESS_CHECKS_ENABLE => [
                'translation' => __('Service freshness checks enabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'icon'        => ['fas', 'clock'],
                'iconPdf'     => 'fa fa-clock',
                'className'   => 'text-primary'
            ],
            self::SYSTEM_FRESHNESS_CHECKS_DISABLE => [
                'translation' => __('Service freshness checks disabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'icon'        => ['fas', 'clock'],
                'iconPdf'     => 'fa fa-clock',
                'className'   => 'text-danger'
            ],
        ];
    }

    /**
     * @return string[]
     */
    public static function getTypes(): array {
        return array_keys(self::getDefinitions());
    }

    /**
     * @return array<string, string> type => translation
     */
    public static function getTranslations(): array {
        $translations = [];
        foreach (self::getDefinitions() as $type => $definition) {
            $translations[$type] = $definition['translation'];
        }
        return $translations;
    }

    /**
     * @return array<string, array{icon: string[], iconPdf: string, className: string}>
     */
    public static function getIconClasses(): array {
        $iconClasses = [];
        foreach (self::getDefinitions() as $type => $definition) {
            $iconClasses[$type] = [
                'icon'      => $definition['icon'],
                'iconPdf'   => $definition['iconPdf'],
                'className' => $definition['className']
            ];
        }
        return $iconClasses;
    }

    /**
     * @return array<string, string> type => category
     */
    public static function getCategories(): array {
        $categories = [];
        foreach (self::getDefinitions() as $type => $definition) {
            $categories[$type] = $definition['category'];
        }
        return $categories;
    }

    /**
     * Labels of the categories, in the order they are shown in the type filter
     *
     * @return array<string, string> category => translation
     */
    public static function getCategoryTranslations(): array {
        return [
            self::CATEGORY_USER            => __('Users'),
            self::CATEGORY_DOWNTIME        => __('Downtimes'),
            self::CATEGORY_ACKNOWLEDGEMENT => __('Acknowledgements'),
            self::CATEGORY_NOTIFICATION    => __('Notifications'),
            self::CATEGORY_CHECK           => __('Checks'),
            self::CATEGORY_SYSTEM          => __('System'),
        ];
    }

    /**
     * Object types (Eventlogs.model) for the filter "Object type"
     *
     * @return array<string, string> model => translation
     */
    public static function getObjectTypeTranslations(): array {
        $objectTypes = [
            'Host'      => __('Host'),
            'Service'   => __('Service'),
            'Hostgroup' => __('Host group'),
            'Container' => __('Container'),
        ];
        if (Plugin::isLoaded('DistributeModule')) {
            $objectTypes['Satellite'] = __('Satellite');
        }
        $objectTypes['User'] = __('User');
        $objectTypes['System'] = __('System');
        return $objectTypes;
    }

    public static function exists(string $type): bool {
        return isset(self::getDefinitions()[$type]);
    }
}
