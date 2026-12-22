<?php

/**
 * This file is part of Galette Activities plugin (https://galette.eu).
 * SPDX-FileCopyrightText: Copyright © 2024-2026 The Galette Team
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

declare(strict_types=1);

use Galette\Core\Plugins\PluginDefinition;

return new PluginDefinition(
    name: 'Galette Activities',    //Name
    desc: 'Activities management', //Short description
    author: 'Johan Cwiklinski',    //Author
    version: '1.2.1',              //Version
    compver: '2.0.0',              //Galette compatible version
    route: 'activities',           //routing name and translation domain
    date: '2026-11-10',            //Release date
    acls: [                        //Permissions needed
        'activities_activities'                                     => 'activities:read',
        'activities_subscriptions'                                  => 'activities:read',
        '/^activities_filter-(activities|subscriptions)list$/'      => 'activities:read',
        '/^activities_(store)?activity_(add|edit)$/'                => 'activities:edit',
        '/^activities_(store)?subscription_(add|edit)$/'            => 'activities:subscription-edit',
        //exact names: Galette catches every route containing "remove" in a regular expression
        'activities_remove_activity'                                => 'activities:remove',
        'activities_do_remove_activity'                             => 'activities:remove',
        'activities_remove_subscription'                            => 'activities:subscription-remove',
        'activities_do_remove_subscription'                         => 'activities:subscription-remove'
    ],
    dbver: 1.1
);
