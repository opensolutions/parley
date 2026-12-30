<?php

/**
 * The MIBs to generate classes for.
 *
 * By default, tables use their names from the MIB. For example, ifTable() for all rows and ifEntry() for one row.
 * 'tables' overrides these: MIB table name => [method for all rows, method for one row].
 */
return [
    'IF-MIB' => [
        'tables' => [
            'ifTable' => ['interfaces', 'interface'],
        ],
    ],
];
