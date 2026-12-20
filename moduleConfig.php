<?php

/**
 * Insurance Reconciliation Report Module Information.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

return [
    'name' => 'Insurance Reconciliation Report',
    'description' => 'Reconciles insurance claims and patient responsibility (deductible/copay split by cash, card, and other) against billed charges, adjustments, and outstanding balances.',
    'version' => '1.0.0',
    'license' => 'GPL-3.0',
    'acl_category' => 'acct',
    'acl_section' => 'rep',
    'require' => [
        'openemr' => '>=8.0.0',
    ],
    'tables' => [],
    'menu' => [
        [
            'label' => 'Insurance Reconciliation',
            'menu_id' => 'rep_insurance_reconciliation',
            'acl' => ['acct', 'rep'],
            'url' => '/interface/modules/custom_modules/oe-module-insurance-reconciliation/public/index.php',
        ],
    ],
];
