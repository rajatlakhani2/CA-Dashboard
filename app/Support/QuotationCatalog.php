<?php

namespace App\Support;

use App\Models\Setting;

/** Ready-made services and firm details for quotations. Every line stays editable on the form. */
class QuotationCatalog
{
    public const BILLING = ['Monthly', 'Quarterly', 'Half-yearly', 'Annual', 'One-time', 'Per event'];

    /** group => [ [service, description, billing], ... ] */
    public static function services(): array
    {
        return [
            'GST' => [
                ['Monthly GST Returns', 'GSTR-1 and GSTR-3B filing, ITC reconciliation with GSTR-2B', 'Monthly'],
                ['Quarterly GST Returns (QRMP)', 'IFF / GSTR-1 and GSTR-3B under QRMP, ITC reconciliation with GSTR-2B', 'Quarterly'],
                ['GST Annual Return', 'GSTR-9 (and GSTR-9C, where applicable) with reconciliation', 'Annual'],
                ['GST Registration', 'Application for GST registration and follow-up till approval', 'One-time'],
            ],
            'Accounting' => [
                ['Monthly Accounting', 'Accounting entries, ledger review and bank reconciliation', 'Monthly'],
                ['Payroll Processing', 'Salary computation, payslips, PF / ESI / PT working and returns', 'Monthly'],
                ['Finalisation of Accounts', 'Preparation of balance sheet, profit and loss account and notes', 'Annual'],
            ],
            'Income tax & TDS' => [
                ['Income Tax Return', 'Computation of income and tax, preparation and filing of return', 'Annual'],
                ['TDS Returns', 'Preparation and filing of TDS statements', 'Quarterly'],
                ['Advance Tax Working', 'Estimation of income and advance tax instalments', 'Quarterly'],
            ],
            'Audit' => [
                ['Tax Audit', 'Audit of accounts and filing of the tax audit report', 'Annual'],
                ['Statutory Audit', 'Audit of financial statements under the Companies Act, 2013 and audit report', 'Annual'],
                ['Internal Audit', 'Review of processes, controls and transactions with periodic reports', 'Quarterly'],
                ['Stock / Concurrent Audit', 'Verification of stock and receivables, audit report for the bank', 'Per event'],
            ],
            'ROC compliance' => [
                ['ROC Annual Compliance', 'Filing of AOC-4 and MGT-7 / MGT-7A, board report and AGM documents', 'Annual'],
                ['Director KYC and Event Filings', 'DIR-3 KYC, DPT-3, MSME-1 and event-based ROC forms', 'Annual'],
                ['LLP Annual Compliance', 'Filing of Form 8 and Form 11 for the LLP', 'Annual'],
                ['Company / LLP Incorporation', 'Name approval, incorporation documents and filing', 'One-time'],
            ],
        ];
    }

    /** The six lines from the firm's standard quotation, ticked by default. */
    public static function defaults(): array
    {
        return ['Monthly GST Returns', 'Monthly Accounting', 'GST Annual Return', 'Income Tax Return', 'Tax Audit', 'TDS Returns'];
    }

    public static function defaultTerms(): string
    {
        return implode("\n", [
            'GST, as applicable, is charged extra.',
            'Fees are payable within 7 days of invoice.',
            'Monthly data to be shared by the 5th of the next month.',
            'Government taxes, interest, late fees and penalties are borne by the client.',
            'Notices, appeals, registrations and certificates are quoted separately.',
            'The client is responsible for the accuracy of information provided.',
        ]);
    }

    public static function firm(): array
    {
        $g = fn ($k, $d) => trim((string) Setting::get($k, '')) !== '' ? Setting::get($k) : $d;

        return [
            'name' => $g('quotation_firm_name', 'RAJAT V. LAKHANI & ASSOCIATES'),
            'tagline' => $g('quotation_tagline', 'Chartered Accountants'),
            'address' => $g('quotation_address', "H-403, Shukan Status,\nNear Jayesh Patel Hospital,\nVandematram City, Ahmedabad - 382481"),
            'email' => $g('quotation_email', $g('company_email', 'rajat@rlassociates.in')),
            'phone' => $g('quotation_phone', '86552 35466'),
            'frn' => $g('quotation_frn', '151432'),
            'signatory' => $g('quotation_signatory', 'RAJAT V. LAKHANI'),
            'designation' => $g('quotation_designation', 'Proprietor'),
            'membership' => $g('quotation_membership_no', '191877'),
            'terms' => $g('quotation_terms', self::defaultTerms()),
            'valid_days' => (int) $g('quotation_valid_days', '30'),
        ];
    }

    public const SETTING_KEYS = ['quotation_firm_name', 'quotation_tagline', 'quotation_address', 'quotation_email', 'quotation_phone', 'quotation_frn',
        'quotation_signatory', 'quotation_designation', 'quotation_membership_no', 'quotation_terms', 'quotation_valid_days'];
}
