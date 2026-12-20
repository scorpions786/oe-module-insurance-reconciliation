<?php

/**
 * Service layer for Insurance Reconciliation Report.
 *
 * Extracts the core payer reconciliation and patient deductible/payment-method
 * breakdown logic without duplicating OpenEMR's core collections report.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

namespace OpenEMR\Modules\InsuranceReconciliation\Services;

use InvalidArgumentException;
use OpenEMR\Common\Database\QueryUtils;

class InsuranceReconciliationService
{
    public static function validateDate(string $date): string
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', trim($date));
        if ($dt === false || $dt->format('Y-m-d') !== trim($date)) {
            throw new InvalidArgumentException('Invalid date format. Expected YYYY-MM-DD.');
        }

        return $dt->format('Y-m-d');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getPayers(): array
    {
        return QueryUtils::fetchRecords(
            'SELECT `id`, `name` FROM `insurance_companies` ORDER BY `name` ASC'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getFacilities(): array
    {
        return QueryUtils::fetchRecords(
            'SELECT `id`, `name` FROM `facility` ORDER BY `name` ASC'
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getProviders(): array
    {
        return QueryUtils::fetchRecords(
            "SELECT `id`, `fname`, `lname`, `username`
             FROM `users`
             WHERE `active` = 1 AND `authorized` = 1
             ORDER BY `lname` ASC, `fname` ASC"
        );
    }

    /**
     * Build invoice-level and payer-summary reconciliation datasets.
     *
     * @return array{
     *   invoices: array<int, array<string, mixed>>,
     *   by_payer: array<string, array<string, mixed>>,
     *   totals: array<string, float>
     * }
     */
    public function getReconciliationReport(
        string $fromDate,
        string $toDate,
        int $payerId = 0,
        int $facilityId = 0,
        int $providerId = 0,
        bool $withBalanceOnly = false
    ): array {
        $from = self::validateDate($fromDate);
        $to = self::validateDate($toDate);

        $where = ['fe.`date` BETWEEN ? AND ?'];
        $binds = [$from . ' 00:00:00', $to . ' 23:59:59'];

        if ($facilityId > 0) {
            $where[] = 'fe.`facility_id` = ?';
            $binds[] = $facilityId;
        }
        if ($providerId > 0) {
            $where[] = 'fe.`provider_id` = ?';
            $binds[] = $providerId;
        }

        $sql = "SELECT
                    fe.`pid`,
                    fe.`encounter`,
                    DATE(fe.`date`) AS service_date,
                    fe.`facility_id`,
                    fe.`provider_id`,
                    f.`name` AS facility_name,
                    pd.`fname` AS pt_fname,
                    pd.`lname` AS pt_lname,
                    pd.`pubpid`,
                    u.`fname` AS prov_fname,
                    u.`lname` AS prov_lname,
                    COALESCE((
                        SELECT SUM(b.`fee`)
                        FROM `billing` b
                        WHERE b.`pid` = fe.`pid`
                          AND b.`encounter` = fe.`encounter`
                          AND b.`activity` = 1
                    ), 0) AS charges,
                    COALESCE((
                        SELECT SUM(aa.`adj_amount`)
                        FROM `ar_activity` aa
                        WHERE aa.`pid` = fe.`pid`
                          AND aa.`encounter` = fe.`encounter`
                          AND aa.`deleted` IS NULL
                    ), 0) AS adjustments,
                    COALESCE((
                        SELECT SUM(aa.`pay_amount`)
                        FROM `ar_activity` aa
                        WHERE aa.`pid` = fe.`pid`
                          AND aa.`encounter` = fe.`encounter`
                          AND aa.`deleted` IS NULL
                          AND aa.`payer_type` > 0
                    ), 0) AS ins_paid,
                    COALESCE((
                        SELECT SUM(aa.`pay_amount`)
                        FROM `ar_activity` aa
                        INNER JOIN `ar_session` ars ON ars.`session_id` = aa.`session_id`
                        WHERE aa.`pid` = fe.`pid`
                          AND aa.`encounter` = fe.`encounter`
                          AND aa.`deleted` IS NULL
                          AND aa.`payer_type` = 0
                          AND LOWER(COALESCE(ars.`payment_method`, '')) = 'cash'
                    ), 0) AS pt_cash,
                    COALESCE((
                        SELECT SUM(aa.`pay_amount`)
                        FROM `ar_activity` aa
                        INNER JOIN `ar_session` ars ON ars.`session_id` = aa.`session_id`
                        WHERE aa.`pid` = fe.`pid`
                          AND aa.`encounter` = fe.`encounter`
                          AND aa.`deleted` IS NULL
                          AND aa.`payer_type` = 0
                          AND LOWER(COALESCE(ars.`payment_method`, '')) IN ('credit_card', 'card', 'debit', 'pos', 'visa', 'mastercard')
                    ), 0) AS pt_card,
                    COALESCE((
                        SELECT SUM(aa.`pay_amount`)
                        FROM `ar_activity` aa
                        LEFT JOIN `ar_session` ars ON ars.`session_id` = aa.`session_id`
                        WHERE aa.`pid` = fe.`pid`
                          AND aa.`encounter` = fe.`encounter`
                          AND aa.`deleted` IS NULL
                          AND aa.`payer_type` = 0
                          AND LOWER(COALESCE(ars.`payment_method`, '')) NOT IN ('cash', 'credit_card', 'card', 'debit', 'pos', 'visa', 'mastercard')
                    ), 0) AS pt_other
                FROM `form_encounter` fe
                INNER JOIN `patient_data` pd ON pd.`pid` = fe.`pid`
                LEFT JOIN `facility` f ON f.`id` = fe.`facility_id`
                LEFT JOIN `users` u ON u.`id` = fe.`provider_id`
                WHERE " . implode(' AND ', $where) . '
                ORDER BY fe.`date` ASC, fe.`encounter` ASC';

        $rows = QueryUtils::fetchRecords($sql, $binds);

        $invoices = [];
        $byPayer = [];
        $totals = [
            'charges' => 0.0,
            'adjustments' => 0.0,
            'ins_paid' => 0.0,
            'pt_cash' => 0.0,
            'pt_card' => 0.0,
            'pt_other' => 0.0,
            'pt_paid' => 0.0,
            'balance' => 0.0,
        ];

        foreach ($rows as $row) {
            $primaryIns = $this->getPrimaryInsuranceOnDate((int)$row['pid'], (string)$row['service_date']);
            $rowPayerId = (int)($primaryIns['payer_id'] ?? 0);

            if ($payerId > 0 && $rowPayerId !== $payerId) {
                continue;
            }

            $charges = round((float)$row['charges'], 2);
            $adjustments = round((float)$row['adjustments'], 2);
            $insPaid = round((float)$row['ins_paid'], 2);
            $ptCash = round((float)$row['pt_cash'], 2);
            $ptCard = round((float)$row['pt_card'], 2);
            $ptOther = round((float)$row['pt_other'], 2);
            $ptPaid = round($ptCash + $ptCard + $ptOther, 2);
            $balance = round($charges - $adjustments - $insPaid - $ptPaid, 2);

            if ($withBalanceOnly && abs($balance) < 0.005) {
                continue;
            }

            $payerName = $primaryIns['payer_name'] ?: 'Self-Pay';
            $policyNumber = $primaryIns['policy_number'] ?? '';

            $invoice = [
                'pid' => (int)$row['pid'],
                'pubpid' => (string)($row['pubpid'] ?? ''),
                'patient_name' => trim((string)$row['pt_lname'] . ', ' . (string)$row['pt_fname']),
                'encounter' => (int)$row['encounter'],
                'service_date' => (string)$row['service_date'],
                'facility_name' => (string)($row['facility_name'] ?? ''),
                'provider_name' => trim((string)($row['prov_fname'] ?? '') . ' ' . (string)($row['prov_lname'] ?? '')),
                'payer_id' => $rowPayerId,
                'payer_name' => $payerName,
                'policy_number' => $policyNumber,
                'charges' => $charges,
                'adjustments' => $adjustments,
                'ins_paid' => $insPaid,
                'pt_cash' => $ptCash,
                'pt_card' => $ptCard,
                'pt_other' => $ptOther,
                'pt_paid' => $ptPaid,
                'balance' => $balance,
            ];

            $invoices[] = $invoice;

            if (!isset($byPayer[$payerName])) {
                $byPayer[$payerName] = [
                    'payer_name' => $payerName,
                    'invoices' => 0,
                    'charges' => 0.0,
                    'adjustments' => 0.0,
                    'ins_paid' => 0.0,
                    'pt_paid' => 0.0,
                    'balance' => 0.0,
                ];
            }
            $byPayer[$payerName]['invoices']++;
            $byPayer[$payerName]['charges'] += $charges;
            $byPayer[$payerName]['adjustments'] += $adjustments;
            $byPayer[$payerName]['ins_paid'] += $insPaid;
            $byPayer[$payerName]['pt_paid'] += $ptPaid;
            $byPayer[$payerName]['balance'] += $balance;

            $totals['charges'] += $charges;
            $totals['adjustments'] += $adjustments;
            $totals['ins_paid'] += $insPaid;
            $totals['pt_cash'] += $ptCash;
            $totals['pt_card'] += $ptCard;
            $totals['pt_other'] += $ptOther;
            $totals['pt_paid'] += $ptPaid;
            $totals['balance'] += $balance;
        }

        ksort($byPayer);

        return [
            'invoices' => $invoices,
            'by_payer' => $byPayer,
            'totals' => $totals,
        ];
    }

    /**
     * Resolve primary insurance active on a given date of service.
     *
     * @return array{payer_id: int, payer_name: string, policy_number: string}
     */
    private function getPrimaryInsuranceOnDate(int $pid, string $serviceDate): array
    {
        $row = QueryUtils::querySingleRow(
            "SELECT id.`provider` AS payer_id,
                    ic.`name` AS payer_name,
                    id.`policy_number`
             FROM `insurance_data` id
             LEFT JOIN `insurance_companies` ic ON ic.`id` = id.`provider`
             WHERE id.`pid` = ?
               AND id.`type` = 'primary'
               AND (id.`date` IS NULL OR id.`date` <= ?)
             ORDER BY id.`date` DESC, id.`id` DESC
             LIMIT 1",
            [$pid, $serviceDate]
        );

        if (!$row || empty($row['payer_id'])) {
            return [
                'payer_id' => 0,
                'payer_name' => 'Self-Pay',
                'policy_number' => '',
            ];
        }

        return [
            'payer_id' => (int)$row['payer_id'],
            'payer_name' => (string)($row['payer_name'] ?? 'Unknown Payer'),
            'policy_number' => (string)($row['policy_number'] ?? ''),
        ];
    }

    /**
     * Guard against spreadsheet CSV formula injection (CWE-1236).
     */
    public static function sanitizeCsvCell(string|int|float|null $value): string
    {
        $str = (string)($value ?? '');
        if ($str !== '' && str_contains("=+-@\t\r", $str[0])) {
            return "'" . $str;
        }

        return $str;
    }
}
