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


/**
 * ITC-3897
 * Central registry of all event log types.
 * Translation, icon, color and category of a type are defined here and nowhere else.
 * The constants are named after the Naemon command. Types logged for several commands are named after the main one
 * (e.g. SCHEDULE_HOST_DOWNTIME also covers SCHEDULE_HOST_SVC_DOWNTIME, ENABLE_HOST_NOTIFICATIONS also ENABLE_HOST_SVC_NOTIFICATIONS).
 */
class EventlogTypes {

    // Category: user
    public const LOGIN = 'login';
    public const USER_DELETE = 'user_delete';
    public const USER_PASSWORD_CHANGE = 'user_password_change';

    // Category: downtime
    public const SCHEDULE_HOST_DOWNTIME = 'host_downtime_create';
    public const SCHEDULE_SVC_DOWNTIME = 'service_downtime_create';
    public const DEL_HOST_DOWNTIME = 'host_downtime_delete';
    public const DEL_SVC_DOWNTIME = 'service_downtime_delete';

    // Category: acknowledgement
    public const ACKNOWLEDGE_HOST_PROBLEM = 'host_ack_create';
    public const REMOVE_HOST_ACKNOWLEDGEMENT = 'host_ack_delete';
    public const ACKNOWLEDGE_SVC_PROBLEM = 'service_ack_create';
    public const REMOVE_SVC_ACKNOWLEDGEMENT = 'service_ack_delete';

    // Category: notification
    public const ENABLE_HOST_NOTIFICATIONS = 'host_notifications_enable';
    public const DISABLE_HOST_NOTIFICATIONS = 'host_notifications_disable';
    public const ENABLE_SVC_NOTIFICATIONS = 'service_notifications_enable';
    public const DISABLE_SVC_NOTIFICATIONS = 'service_notifications_disable';
    public const SEND_CUSTOM_HOST_NOTIFICATION = 'host_custom_notification';
    public const SEND_CUSTOM_SVC_NOTIFICATION = 'service_custom_notification';

    // Category: check
    public const ENABLE_HOST_FLAP_DETECTION = 'host_flapdetection_enable';
    public const DISABLE_HOST_FLAP_DETECTION = 'host_flapdetection_disable';
    public const ENABLE_SVC_FLAP_DETECTION = 'service_flapdetection_enable';
    public const DISABLE_SVC_FLAP_DETECTION = 'service_flapdetection_disable';
    public const SCHEDULE_FORCED_HOST_CHECK = 'host_reschedule';
    public const SCHEDULE_FORCED_SVC_CHECK = 'service_reschedule';
    public const PROCESS_HOST_CHECK_RESULT = 'host_passive_result';
    public const PROCESS_SERVICE_CHECK_RESULT = 'service_passive_result';
    public const ENABLE_HOST_CHECK = 'host_check_enable';
    public const DISABLE_HOST_CHECK = 'host_check_disable';
    public const ENABLE_SVC_CHECK = 'service_check_enable';
    public const DISABLE_SVC_CHECK = 'service_check_disable';

    // Category: system (instance wide commands, model = System)
    public const ENABLE_NOTIFICATIONS = 'system_notifications_enable';
    public const DISABLE_NOTIFICATIONS = 'system_notifications_disable';
    public const ENABLE_FLAP_DETECTION = 'system_flapdetection_enable';
    public const DISABLE_FLAP_DETECTION = 'system_flapdetection_disable';
    public const ENABLE_SERVICE_FRESHNESS_CHECKS = 'system_freshness_checks_enable';
    public const DISABLE_SERVICE_FRESHNESS_CHECKS = 'system_freshness_checks_disable';

    public const CATEGORY_USER = 'user';
    public const CATEGORY_DOWNTIME = 'downtime';
    public const CATEGORY_ACKNOWLEDGEMENT = 'acknowledgement';
    public const CATEGORY_NOTIFICATION = 'notification';
    public const CATEGORY_CHECK = 'check';
    public const CATEGORY_SYSTEM = 'system';

    /**
     * @return array<string, array{translation: string, category: string, model: string, icon: string[], iconPdf: string, className: string}>
     */
    public static function getDefinitions(): array {
        return [
            self::LOGIN                => [
                'translation' => __('User Login'),
                'category'    => self::CATEGORY_USER,
                'model'       => 'User',
                'icon'        => ['fas', 'door-open'],
                'iconPdf'     => 'fa fa-door-open',
                'className'   => 'text-success'
            ],
            self::USER_DELETE          => [
                'translation' => __('User Delete'),
                'category'    => self::CATEGORY_USER,
                'model'       => 'User',
                'icon'        => ['fas', 'trash'],
                'iconPdf'     => 'fa fa-trash',
                'className'   => 'text-danger'
            ],
            self::USER_PASSWORD_CHANGE => [
                'translation' => __('User Password Change'),
                'category'    => self::CATEGORY_USER,
                'model'       => 'User',
                'icon'        => ['fas', 'key'],
                'iconPdf'     => 'fa fa-key',
                'className'   => 'text-primary'
            ],
            self::SCHEDULE_HOST_DOWNTIME => [
                'translation' => __('Host downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'model'       => 'Host',
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-primary'
            ],
            self::DEL_HOST_DOWNTIME    => [
                'translation' => __('Host downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'model'       => 'Host',
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-danger'
            ],
            self::DEL_SVC_DOWNTIME => [
                'translation' => __('Service downtime deleted'),
                'category'    => self::CATEGORY_DOWNTIME,
                'model'       => 'Service',
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-danger'
            ],
            self::SCHEDULE_SVC_DOWNTIME => [
                'translation' => __('Service downtime created'),
                'category'    => self::CATEGORY_DOWNTIME,
                'model'       => 'Service',
                'icon'        => ['fas', 'power-off'],
                'iconPdf'     => 'fa fa-power-off',
                'className'   => 'text-primary'
            ],
            self::ACKNOWLEDGE_HOST_PROBLEM         => [
                'translation' => __('Host acknowledged'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'model'       => 'Host',
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-primary'
            ],
            self::REMOVE_HOST_ACKNOWLEDGEMENT         => [
                'translation' => __('Host acknowledgement deleted'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'model'       => 'Host',
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-danger'
            ],
            self::ACKNOWLEDGE_SVC_PROBLEM      => [
                'translation' => __('Service acknowledged'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'model'       => 'Service',
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-primary'
            ],
            self::REMOVE_SVC_ACKNOWLEDGEMENT      => [
                'translation' => __('Service acknowledgement deleted'),
                'category'    => self::CATEGORY_ACKNOWLEDGEMENT,
                'model'       => 'Service',
                'icon'        => ['fas', 'user'],
                'iconPdf'     => 'fa fa-user',
                'className'   => 'text-danger'
            ],
            self::ENABLE_HOST_NOTIFICATIONS  => [
                'translation' => __('Host notifications enabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'model'       => 'Host',
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-primary'
            ],
            self::DISABLE_HOST_NOTIFICATIONS => [
                'translation' => __('Host notifications disabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'model'       => 'Host',
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-danger'
            ],
            self::ENABLE_SVC_NOTIFICATIONS  => [
                'translation' => __('Service notifications enabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'model'       => 'Service',
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-primary'
            ],
            self::DISABLE_SVC_NOTIFICATIONS => [
                'translation' => __('Service notifications disabled'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'model'       => 'Service',
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-danger'
            ],
            self::SEND_CUSTOM_HOST_NOTIFICATION   => [
                'translation' => __('Custom host notification sent'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'model'       => 'Host',
                'icon'        => ['fas', 'paper-plane'],
                'iconPdf'     => 'fa fa-paper-plane',
                'className'   => 'text-primary'
            ],
            self::SEND_CUSTOM_SVC_NOTIFICATION => [
                'translation' => __('Custom service notification sent'),
                'category'    => self::CATEGORY_NOTIFICATION,
                'model'       => 'Service',
                'icon'        => ['fas', 'paper-plane'],
                'iconPdf'     => 'fa fa-paper-plane',
                'className'   => 'text-primary'
            ],
            self::ENABLE_HOST_FLAP_DETECTION  => [
                'translation' => __('Host flap detection enabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Host',
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-primary'
            ],
            self::DISABLE_HOST_FLAP_DETECTION => [
                'translation' => __('Host flap detection disabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Host',
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-danger'
            ],
            self::SCHEDULE_FORCED_HOST_CHECK            => [
                'translation' => __('Host check rescheduled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Host',
                'icon'        => ['fas', 'refresh'],
                'iconPdf'     => 'fa fa-refresh',
                'className'   => 'text-primary'
            ],
            self::SCHEDULE_FORCED_SVC_CHECK         => [
                'translation' => __('Service check rescheduled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Service',
                'icon'        => ['fas', 'refresh'],
                'iconPdf'     => 'fa fa-refresh',
                'className'   => 'text-primary'
            ],
            self::PROCESS_HOST_CHECK_RESULT        => [
                'translation' => __('Passive host check result submitted'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Host',
                'icon'        => ['fas', 'download'],
                'iconPdf'     => 'fa fa-download',
                'className'   => 'text-primary'
            ],
            self::PROCESS_SERVICE_CHECK_RESULT     => [
                'translation' => __('Passive service check result submitted'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Service',
                'icon'        => ['fas', 'download'],
                'iconPdf'     => 'fa fa-download',
                'className'   => 'text-primary'
            ],
            self::ENABLE_SVC_FLAP_DETECTION  => [
                'translation' => __('Service flap detection enabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Service',
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-primary'
            ],
            self::DISABLE_SVC_FLAP_DETECTION => [
                'translation' => __('Service flap detection disabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Service',
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-danger'
            ],
            self::ENABLE_HOST_CHECK => [
                'translation' => __('Host check enabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Host',
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-primary'
            ],
            self::DISABLE_HOST_CHECK => [
                'translation' => __('Host check disabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Host',
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-danger'
            ],
            self::ENABLE_SVC_CHECK => [
                'translation' => __('Service check enabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Service',
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-primary'
            ],
            self::DISABLE_SVC_CHECK => [
                'translation' => __('Service check disabled'),
                'category'    => self::CATEGORY_CHECK,
                'model'       => 'Service',
                'icon'        => ['fas', 'stethoscope'],
                'iconPdf'     => 'fa fa-stethoscope',
                'className'   => 'text-danger'
            ],
            self::ENABLE_NOTIFICATIONS => [
                'translation' => __('Notifications enabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'model'       => 'System',
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-primary'
            ],
            self::DISABLE_NOTIFICATIONS => [
                'translation' => __('Notifications disabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'model'       => 'System',
                'icon'        => ['fas', 'envelope'],
                'iconPdf'     => 'fa fa-envelope',
                'className'   => 'text-danger'
            ],
            self::ENABLE_FLAP_DETECTION => [
                'translation' => __('Flap detection enabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'model'       => 'System',
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-primary'
            ],
            self::DISABLE_FLAP_DETECTION => [
                'translation' => __('Flap detection disabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'model'       => 'System',
                'icon'        => ['fas', 'adjust'],
                'iconPdf'     => 'fa fa-adjust',
                'className'   => 'text-danger'
            ],
            self::ENABLE_SERVICE_FRESHNESS_CHECKS => [
                'translation' => __('Service freshness checks enabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'model'       => 'System',
                'icon'        => ['fas', 'clock'],
                'iconPdf'     => 'fa fa-clock',
                'className'   => 'text-primary'
            ],
            self::DISABLE_SERVICE_FRESHNESS_CHECKS => [
                'translation' => __('Service freshness checks disabled globally'),
                'category'    => self::CATEGORY_SYSTEM,
                'model'       => 'System',
                'icon'        => ['fas', 'clock'],
                'iconPdf'     => 'fa fa-clock',
                'className'   => 'text-danger'
            ],
        ];
    }

    /**
     * @param string|null $model Only the types of this object type (Eventlogs.model, e.g. Host), null = all types
     * @return string[]
     */
    public static function getTypes(?string $model = null): array {
        return array_keys(self::getCategories($model));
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
     * @param string|null $model Only the types of this object type (Eventlogs.model, e.g. Host), null = all types
     * @return array<string, string> type => category
     */
    public static function getCategories(?string $model = null): array {
        $categories = [];
        foreach (self::getDefinitions() as $type => $definition) {
            if ($model !== null && $definition['model'] !== $model) {
                continue;
            }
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
            'Host'    => __('Host'),
            'Service' => __('Service'),
        ];
        $objectTypes['User'] = __('User');
        $objectTypes['System'] = __('System');
        return $objectTypes;
    }
}
