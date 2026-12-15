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
    compver: '1.4.0',              //Galette compatible version
    route: 'activities',           //routing name and translation domain
    date: '2026-11-10',            //Release date
    acls: [                        //Permissions needed
        '/activities_.*/'           => 'staff'
    ],
    dbver: 1.1
);
