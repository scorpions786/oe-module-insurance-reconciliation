# Insurance Reconciliation Report Module

An OpenEMR 8.x custom module that reconciles insurance payments, contractual adjustments, and patient responsibility (deductible/copay split by cash, card, and other payment methods) against billed encounter charges.

## Why a Dedicated Module
Instead of duplicating OpenEMR's core `collections_report.php`, this module isolates the payer reconciliation summary, patient deductible/copay split, "with balance only" filter, and formula-safe CSV export into a clean, maintainable extension.

## Security & ACLs
- Requires `acct` / `rep` permission via `AclMain::aclCheckCore()`.
- POST filtering and CSV export verify CSRF tokens (`CsrfUtils` + `SessionWrapperFactory`).
- Parameterized `QueryUtils` queries throughout; voided AR rows (`deleted IS NOT NULL`) and inactive billing lines (`activity != 1`) are excluded.
- Print headers use core `FacilityService` data with full escaping (no hardcoded branding assets).
- CSV exports neutralize spreadsheet formula prefixes (`=`, `+`, `-`, `@`, tab, CR).

## Installation
1. Place this directory under `interface/modules/custom_modules/oe-module-insurance-reconciliation`.
2. Open **Modules â†’ Manage Modules â†’ Unregistered** in OpenEMR.
3. Register, install, and enable **Insurance Reconciliation Report**.
4. Open **Reports â†’ Insurance â†’ Insurance Reconciliation**.
## Contributors
- [scorpions786](https://github.com/scorpions786)
- [Surdok](https://github.com/Surdok)
