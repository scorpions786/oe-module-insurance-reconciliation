<?php

/**
 * Insurance Reconciliation Report UI.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

require_once dirname(__DIR__, 4) . '/globals.php';

use OpenEMR\Common\Acl\AccessDeniedHelper;
use OpenEMR\Common\Acl\AclMain;
use OpenEMR\Common\Csrf\CsrfUtils;
use OpenEMR\Common\Session\SessionWrapperFactory;
use OpenEMR\Core\Header;
use OpenEMR\Modules\InsuranceReconciliation\Services\InsuranceReconciliationService;
use OpenEMR\Services\FacilityService;

if (!AclMain::aclCheckCore('acct', 'rep')) {
    AccessDeniedHelper::denyWithTemplate(
        'ACL check failed for acct/rep: Insurance Reconciliation Report',
        xl('Insurance Reconciliation Report')
    );
}

$session = SessionWrapperFactory::getInstance()->getActiveSession();
$csrfToken = CsrfUtils::collectCsrfToken($session);

$service = new InsuranceReconciliationService();
$facilityService = new FacilityService();
$primaryFacility = $facilityService->getPrimaryBusinessEntity(['useLegacyImplementation' => true]) ?: [];

$payers = $service->getPayers();
$facilities = $service->getFacilities();
$providers = $service->getProviders();

$today = date('Y-m-d');
$defaultFrom = date('Y-m-01');
$fromDate = $defaultFrom;
$toDate = $today;
$payerId = max(0, (int)($_POST['payer_id'] ?? 0));
$facilityId = max(0, (int)($_POST['facility_id'] ?? 0));
$providerId = max(0, (int)($_POST['provider_id'] ?? 0));
$withBalanceOnly = isset($_POST['with_balance_only']);
$showPaymentDetails = isset($_POST['show_payment_details']);
$filterError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!CsrfUtils::verifyCsrfToken((string)($_POST['csrf_token_form'] ?? ''), $session)) {
        CsrfUtils::csrfNotVerified();
    }

    try {
        $fromDate = InsuranceReconciliationService::validateDate((string)($_POST['from_date'] ?? $defaultFrom));
        $toDate = InsuranceReconciliationService::validateDate((string)($_POST['to_date'] ?? $today));
    } catch (\InvalidArgumentException) {
        $filterError = xl('Invalid date format supplied; using current month defaults.');
        $fromDate = $defaultFrom;
        $toDate = $today;
    }
}

$report = $service->getReconciliationReport(
    $fromDate,
    $toDate,
    $payerId,
    $facilityId,
    $providerId,
    $withBalanceOnly
);

if (($_POST['export_csv'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="insurance_reconciliation_' . $fromDate . '_to_' . $toDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'Service Date',
        'Encounter',
        'Patient ID',
        'Patient Name',
        'Payer',
        'Policy Number',
        'Provider',
        'Facility',
        'Charges',
        'Adjustments',
        'Insurance Paid',
        'Patient Cash',
        'Patient Card',
        'Patient Other',
        'Patient Total (Deductible/Copay)',
        'Balance',
    ]);
    foreach ($report['invoices'] as $inv) {
        fputcsv($out, [
            InsuranceReconciliationService::sanitizeCsvCell($inv['service_date']),
            $inv['encounter'],
            InsuranceReconciliationService::sanitizeCsvCell($inv['pubpid'] ?: (string)$inv['pid']),
            InsuranceReconciliationService::sanitizeCsvCell($inv['patient_name']),
            InsuranceReconciliationService::sanitizeCsvCell($inv['payer_name']),
            InsuranceReconciliationService::sanitizeCsvCell($inv['policy_number']),
            InsuranceReconciliationService::sanitizeCsvCell($inv['provider_name']),
            InsuranceReconciliationService::sanitizeCsvCell($inv['facility_name']),
            number_format($inv['charges'], 2, '.', ''),
            number_format($inv['adjustments'], 2, '.', ''),
            number_format($inv['ins_paid'], 2, '.', ''),
            number_format($inv['pt_cash'], 2, '.', ''),
            number_format($inv['pt_card'], 2, '.', ''),
            number_format($inv['pt_other'], 2, '.', ''),
            number_format($inv['pt_paid'], 2, '.', ''),
            number_format($inv['balance'], 2, '.', ''),
        ]);
    }
    fclose($out);
    exit;
}

$totals = $report['totals'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo xlt('Insurance Reconciliation Report'); ?></title>
    <?php Header::setupHeader(['common']); ?>
</head>
<body class="body_top">
<div class="container-fluid py-3">
    <div class="d-none d-print-block mb-3 border-bottom pb-2">
        <h4 class="mb-0"><?php echo text((string)($primaryFacility['name'] ?? '')); ?></h4>
        <div class="small text-muted">
            <?php echo text((string)($primaryFacility['street'] ?? '')); ?>
            <?php if (!empty($primaryFacility['phone'])) : ?>
                &middot; <?php echo text((string)$primaryFacility['phone']); ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h2 class="mb-0"><?php echo xlt('Insurance Reconciliation Report'); ?></h2>
            <small class="text-muted">
                <?php echo text($fromDate); ?> &ndash; <?php echo text($toDate); ?>
            </small>
        </div>
        <button type="button" class="btn btn-outline-secondary btn-sm d-print-none" id="btn-print">
            <?php echo xlt('Print'); ?>
        </button>
    </div>

    <?php if ($filterError !== '') : ?>
        <div class="alert alert-warning"><?php echo text($filterError); ?></div>
    <?php endif; ?>

    <form method="post" action="index.php" class="card card-body mb-3 d-print-none">
        <input type="hidden" name="csrf_token_form" value="<?php echo attr($csrfToken); ?>">
        <div class="form-row align-items-end">
            <div class="col-md-2 mb-2">
                <label for="from_date"><?php echo xlt('From'); ?></label>
                <input type="date" class="form-control form-control-sm" id="from_date" name="from_date" value="<?php echo attr($fromDate); ?>">
            </div>
            <div class="col-md-2 mb-2">
                <label for="to_date"><?php echo xlt('To'); ?></label>
                <input type="date" class="form-control form-control-sm" id="to_date" name="to_date" value="<?php echo attr($toDate); ?>">
            </div>
            <div class="col-md-3 mb-2">
                <label for="payer_id"><?php echo xlt('Insurance Payer'); ?></label>
                <select class="form-control form-control-sm" id="payer_id" name="payer_id">
                    <option value="0"><?php echo xlt('All Payers'); ?></option>
                    <?php foreach ($payers as $payer) : ?>
                        <option value="<?php echo attr((string)$payer['id']); ?>" <?php echo $payerId === (int)$payer['id'] ? 'selected' : ''; ?>>
                            <?php echo text((string)$payer['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 mb-2">
                <label for="facility_id"><?php echo xlt('Facility'); ?></label>
                <select class="form-control form-control-sm" id="facility_id" name="facility_id">
                    <option value="0"><?php echo xlt('All Facilities'); ?></option>
                    <?php foreach ($facilities as $facility) : ?>
                        <option value="<?php echo attr((string)$facility['id']); ?>" <?php echo $facilityId === (int)$facility['id'] ? 'selected' : ''; ?>>
                            <?php echo text((string)$facility['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 mb-2">
                <label for="provider_id"><?php echo xlt('Provider'); ?></label>
                <select class="form-control form-control-sm" id="provider_id" name="provider_id">
                    <option value="0"><?php echo xlt('All Providers'); ?></option>
                    <?php foreach ($providers as $provider) : ?>
                        <?php $provName = trim((string)$provider['fname'] . ' ' . (string)$provider['lname']) ?: (string)$provider['username']; ?>
                        <option value="<?php echo attr((string)$provider['id']); ?>" <?php echo $providerId === (int)$provider['id'] ? 'selected' : ''; ?>>
                            <?php echo text($provName); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="d-flex flex-wrap justify-content-between align-items-center mt-2">
            <div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="with_balance_only" name="with_balance_only" <?php echo $withBalanceOnly ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="with_balance_only"><?php echo xlt('With Balance Only'); ?></label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" id="show_payment_details" name="show_payment_details" <?php echo $showPaymentDetails ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="show_payment_details"><?php echo xlt('Show Cash/Card/Other Breakdown'); ?></label>
                </div>
            </div>
            <div>
                <button type="submit" class="btn btn-primary btn-sm mr-1"><?php echo xlt('Run Report'); ?></button>
                <button type="submit" name="export_csv" value="1" class="btn btn-outline-success btn-sm"><?php echo xlt('Export CSV'); ?></button>
            </div>
        </div>
    </form>

    <div class="row mb-3">
        <div class="col-md-2 mb-2">
            <div class="card card-body text-center p-2">
                <small class="text-muted"><?php echo xlt('Charges'); ?></small>
                <strong><?php echo text(number_format($totals['charges'], 2)); ?></strong>
            </div>
        </div>
        <div class="col-md-2 mb-2">
            <div class="card card-body text-center p-2">
                <small class="text-muted"><?php echo xlt('Adjustments'); ?></small>
                <strong><?php echo text(number_format($totals['adjustments'], 2)); ?></strong>
            </div>
        </div>
        <div class="col-md-2 mb-2">
            <div class="card card-body text-center p-2">
                <small class="text-muted"><?php echo xlt('Insurance Paid'); ?></small>
                <strong><?php echo text(number_format($totals['ins_paid'], 2)); ?></strong>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card card-body text-center p-2">
                <small class="text-muted"><?php echo xlt('Patient Paid (Deductible/Copay)'); ?></small>
                <strong><?php echo text(number_format($totals['pt_paid'], 2)); ?></strong>
            </div>
        </div>
        <div class="col-md-3 mb-2">
            <div class="card card-body text-center p-2">
                <small class="text-muted"><?php echo xlt('Outstanding Balance'); ?></small>
                <strong class="<?php echo $totals['balance'] > 0.009 ? 'text-danger' : 'text-success'; ?>">
                    <?php echo text(number_format($totals['balance'], 2)); ?>
                </strong>
            </div>
        </div>
    </div>

    <h5><?php echo xlt('Payer Summary'); ?></h5>
    <div class="table-responsive mb-4">
        <table class="table table-sm table-bordered table-striped">
            <thead>
            <tr>
                <th><?php echo xlt('Payer'); ?></th>
                <th class="text-right"><?php echo xlt('Invoices'); ?></th>
                <th class="text-right"><?php echo xlt('Charges'); ?></th>
                <th class="text-right"><?php echo xlt('Adjustments'); ?></th>
                <th class="text-right"><?php echo xlt('Insurance Paid'); ?></th>
                <th class="text-right"><?php echo xlt('Patient Paid'); ?></th>
                <th class="text-right"><?php echo xlt('Balance'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php if ($report['by_payer'] === []) : ?>
                <tr>
                    <td colspan="7" class="text-center text-muted py-3"><?php echo xlt('No matching encounters found.'); ?></td>
                </tr>
            <?php else : ?>
                <?php foreach ($report['by_payer'] as $summary) : ?>
                    <tr>
                        <td><?php echo text($summary['payer_name']); ?></td>
                        <td class="text-right"><?php echo text((string)$summary['invoices']); ?></td>
                        <td class="text-right"><?php echo text(number_format($summary['charges'], 2)); ?></td>
                        <td class="text-right"><?php echo text(number_format($summary['adjustments'], 2)); ?></td>
                        <td class="text-right"><?php echo text(number_format($summary['ins_paid'], 2)); ?></td>
                        <td class="text-right"><?php echo text(number_format($summary['pt_paid'], 2)); ?></td>
                        <td class="text-right font-weight-bold"><?php echo text(number_format($summary['balance'], 2)); ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <h5><?php echo xlt('Invoice Details'); ?></h5>
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-striped">
            <thead>
            <tr>
                <th><?php echo xlt('Date'); ?></th>
                <th><?php echo xlt('Encounter'); ?></th>
                <th><?php echo xlt('Patient'); ?></th>
                <th><?php echo xlt('Payer'); ?></th>
                <th><?php echo xlt('Policy #'); ?></th>
                <th class="text-right"><?php echo xlt('Charges'); ?></th>
                <th class="text-right"><?php echo xlt('Adj'); ?></th>
                <th class="text-right"><?php echo xlt('Ins Paid'); ?></th>
                <?php if ($showPaymentDetails) : ?>
                    <th class="text-right"><?php echo xlt('Pt Cash'); ?></th>
                    <th class="text-right"><?php echo xlt('Pt Card'); ?></th>
                    <th class="text-right"><?php echo xlt('Pt Other'); ?></th>
                <?php endif; ?>
                <th class="text-right"><?php echo xlt('Pt Total'); ?></th>
                <th class="text-right"><?php echo xlt('Balance'); ?></th>
            </tr>
            </thead>
            <tbody>
            <?php if ($report['invoices'] === []) : ?>
                <tr>
                    <td colspan="<?php echo $showPaymentDetails ? '13' : '10'; ?>" class="text-center text-muted py-3">
                        <?php echo xlt('No matching invoices found.'); ?>
                    </td>
                </tr>
            <?php else : ?>
                <?php foreach ($report['invoices'] as $inv) : ?>
                    <tr>
                        <td><?php echo text($inv['service_date']); ?></td>
                        <td><?php echo text((string)$inv['encounter']); ?></td>
                        <td><?php echo text($inv['patient_name']); ?></td>
                        <td><?php echo text($inv['payer_name']); ?></td>
                        <td><?php echo text($inv['policy_number']); ?></td>
                        <td class="text-right"><?php echo text(number_format($inv['charges'], 2)); ?></td>
                        <td class="text-right"><?php echo text(number_format($inv['adjustments'], 2)); ?></td>
                        <td class="text-right"><?php echo text(number_format($inv['ins_paid'], 2)); ?></td>
                        <?php if ($showPaymentDetails) : ?>
                            <td class="text-right"><?php echo text(number_format($inv['pt_cash'], 2)); ?></td>
                            <td class="text-right"><?php echo text(number_format($inv['pt_card'], 2)); ?></td>
                            <td class="text-right"><?php echo text(number_format($inv['pt_other'], 2)); ?></td>
                        <?php endif; ?>
                        <td class="text-right"><?php echo text(number_format($inv['pt_paid'], 2)); ?></td>
                        <td class="text-right font-weight-bold <?php echo $inv['balance'] > 0.009 ? 'text-danger' : ''; ?>">
                            <?php echo text(number_format($inv['balance'], 2)); ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<script src="assets/js/insurance-reconciliation.js"></script>
</body>
</html>
