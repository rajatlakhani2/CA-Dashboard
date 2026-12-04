<?php

namespace App\Support;

/** Starter lists for Checklists & notes (each firm can edit or delete them). Items are [English, Gujarati]. */
class DocListCatalog
{
    public const CATEGORIES = ['DSC', 'GST', 'Income tax', 'Audit', 'Company / LLP', 'Registration', 'Note', 'Other'];

    public static function defaults(): array
    {
        return [
            'dsc_individual' => ['DSC – Individual (Class 3)', 'DSC', [
                ['PAN card', 'PAN કાર્ડ'],
                ['Aadhaar card (mobile linked, for OTP)', 'આધાર કાર્ડ (OTP માટે મોબાઇલ લિંક)'],
                ['Passport-size photo', 'પાસપોર્ટ સાઇઝ ફોટો'],
                ['Mobile number and email ID', 'મોબાઇલ નંબર અને ઇમેઇલ'],
                ['Video verification on the link we send', 'અમે મોકલેલી લિંક પર વિડિયો વેરિફિકેશન'],
            ], 'Validity usually 1 or 2 years. Keep the token PIN in Passwords → Firm logins or the client’s logins.'],
            'dsc_organisation' => ['DSC – Organisation (company / LLP / firm)', 'DSC', [
                ['PAN and Aadhaar of the authorised signatory', 'અધિકૃત સહી કરનારના PAN અને આધાર'],
                ['Photo of the authorised signatory', 'અધિકૃત સહી કરનારનો ફોટો'],
                ['Organisation PAN', 'સંસ્થાનો PAN'],
                ['Certificate of incorporation / partnership deed', 'ઇન્કોર્પોરેશન સર્ટિફિકેટ / ભાગીદારી ખત'],
                ['Authorisation letter or board resolution on letterhead', 'લેટરહેડ પર ઓથોરાઇઝેશન લેટર / બોર્ડ રિઝોલ્યુશન'],
                ['GST certificate (if registered)', 'GST સર્ટિફિકેટ (જો હોય તો)'],
                ['Mobile number and email ID', 'મોબાઇલ નંબર અને ઇમેઇલ'],
            ], null],
            'gst_proprietor' => ['New GST registration – Proprietor', 'GST', [
                ['PAN card of proprietor', 'માલિકનું PAN કાર્ડ'],
                ['Aadhaar card (mobile linked)', 'આધાર કાર્ડ (મોબાઇલ લિંક)'],
                ['Passport-size photo', 'પાસપોર્ટ સાઇઝ ફોટો'],
                ['Business address proof (electricity bill / property tax bill)', 'ધંધાના સરનામાનો પુરાવો (લાઇટ બિલ / મિલકત વેરા બિલ)'],
                ['Rent agreement and owner’s NOC (if rented)', 'ભાડા કરાર અને માલિકનું NOC (ભાડે હોય તો)'],
                ['Cancelled cheque or bank statement', 'કેન્સલ ચેક અથવા બેંક સ્ટેટમેન્ટ'],
                ['Mobile number and email ID', 'મોબાઇલ નંબર અને ઇમેઇલ'],
                ['Main goods / services and HSN/SAC if known', 'મુખ્ય માલ / સેવાઓ અને HSN/SAC (જાણતા હો તો)'],
            ], null],
            'gst_entity' => ['New GST registration – Company / LLP / Partnership', 'GST', [
                ['PAN of the entity', 'સંસ્થાનો PAN'],
                ['Certificate of incorporation / LLP agreement / partnership deed', 'ઇન્કોર્પોરેશન સર્ટિફિકેટ / LLP કરાર / ભાગીદારી ખત'],
                ['PAN, Aadhaar and photo of each director / partner', 'દરેક ડિરેક્ટર / ભાગીદારના PAN, આધાર અને ફોટો'],
                ['Board resolution / authorisation letter for the signatory', 'સહી કરનાર માટે બોર્ડ રિઝોલ્યુશન / ઓથોરાઇઝેશન લેટર'],
                ['Business address proof, rent agreement and NOC', 'સરનામાનો પુરાવો, ભાડા કરાર અને NOC'],
                ['Cancelled cheque or bank statement', 'કેન્સલ ચેક અથવા બેંક સ્ટેટમેન્ટ'],
                ['DSC of the authorised signatory (company / LLP)', 'અધિકૃત સહી કરનારનું DSC (કંપની / LLP)'],
            ], null],
            'itr_salary' => ['ITR – Salaried / individual', 'Income tax', [
                ['Form 16 from employer', 'એમ્પ્લોયરનું Form 16'],
                ['Bank statements and interest certificates', 'બેંક સ્ટેટમેન્ટ અને વ્યાજ સર્ટિફિકેટ'],
                ['Investment proofs (LIC, PPF, ELSS, mediclaim)', 'રોકાણના પુરાવા (LIC, PPF, ELSS, મેડિક્લેમ)'],
                ['Home loan interest certificate', 'હોમ લોન વ્યાજ સર્ટિફિકેટ'],
                ['Capital gains statement (shares / mutual funds / property)', 'કેપિટલ ગેઇન સ્ટેટમેન્ટ (શેર / મ્યુચ્યુઅલ ફંડ / મિલકત)'],
                ['Rent receipts (for HRA)', 'ભાડાની પહોંચ (HRA માટે)'],
                ['Income-tax portal login (if not with us)', 'ઇન્કમટેક્સ પોર્ટલ લોગિન (અમારી પાસે ન હોય તો)'],
            ], 'We download AIS / 26AS ourselves.'],
            'itr_business' => ['ITR – Business / profession', 'Income tax', [
                ['Bank statements of all accounts for the year', 'વર્ષના બધા બેંક ખાતાના સ્ટેટમેન્ટ'],
                ['Sales and purchase registers / bills', 'વેચાણ અને ખરીદી રજિસ્ટર / બિલ'],
                ['Expense bills and vouchers', 'ખર્ચના બિલ અને વાઉચર'],
                ['Loan statements and interest certificates', 'લોન સ્ટેટમેન્ટ અને વ્યાજ સર્ટિફિકેટ'],
                ['Fixed asset purchase / sale bills', 'સ્થાયી મિલકત ખરીદી / વેચાણના બિલ'],
                ['Closing stock as on 31 March', '31 માર્ચનો બાકી સ્ટોક'],
                ['Investment proofs', 'રોકાણના પુરાવા'],
                ['Tally backup (if books kept)', 'Tally બેકઅપ (જો હિસાબ રાખતા હો)'],
            ], null],
            'tax_audit' => ['Tax audit / statutory audit', 'Audit', [
                ['Tally backup / books of accounts', 'Tally બેકઅપ / હિસાબના ચોપડા'],
                ['Bank statements and bank reconciliations', 'બેંક સ્ટેટમેન્ટ અને બેંક રિકન્સિલિએશન'],
                ['Fixed asset register with bills', 'બિલ સાથે સ્થાયી મિલકત રજિસ્ટર'],
                ['Closing stock statement', 'બાકી સ્ટોક સ્ટેટમેન્ટ'],
                ['Loan, debtor and creditor confirmations', 'લોન, દેવાદાર અને લેણદારના કન્ફર્મેશન'],
                ['GST returns and reconciliation', 'GST રિટર્ન અને રિકન્સિલિએશન'],
                ['TDS returns and challans', 'TDS રિટર્ન અને ચલણ'],
                ['MSME status of suppliers', 'સપ્લાયરોનો MSME સ્ટેટસ'],
                ['Previous year audit report', 'ગયા વર્ષનો ઓડિટ રિપોર્ટ'],
            ], null],
            'pan_individual' => ['New PAN – Individual', 'Registration', [
                ['Aadhaar card', 'આધાર કાર્ડ'],
                ['Passport-size photo', 'પાસપોર્ટ સાઇઝ ફોટો'],
                ['Signature on white paper', 'સફેદ કાગળ પર સહી'],
                ['Mobile number and email ID', 'મોબાઇલ નંબર અને ઇમેઇલ'],
            ], null],
            'udyam' => ['Udyam (MSME) registration', 'Registration', [
                ['Aadhaar of proprietor / partner / director', 'માલિક / ભાગીદાર / ડિરેક્ટરનું આધાર'],
                ['PAN of the business', 'ધંધાનો PAN'],
                ['GSTIN (if registered)', 'GSTIN (જો હોય તો)'],
                ['Bank account number and IFSC', 'બેંક ખાતા નંબર અને IFSC'],
                ['Main business activity', 'મુખ્ય ધંધાકીય પ્રવૃત્તિ'],
                ['Number of employees, investment and turnover', 'કર્મચારીઓની સંખ્યા, રોકાણ અને ટર્નઓવર'],
            ], null],
            'company_incorporation' => ['Company / LLP incorporation', 'Company / LLP', [
                ['PAN, Aadhaar and photo of each director / partner', 'દરેક ડિરેક્ટર / ભાગીદારના PAN, આધાર અને ફોટો'],
                ['Address proof of each director (bank statement / utility bill, not older than 2 months)', 'દરેક ડિરેક્ટરનો સરનામાનો પુરાવો (2 મહિનાથી જૂનો નહીં)'],
                ['Mobile number and email of each director', 'દરેક ડિરેક્ટરનો મોબાઇલ અને ઇમેઇલ'],
                ['Registered office proof (utility bill) and owner’s NOC', 'રજિસ્ટર્ડ ઓફિસનો પુરાવો (લાઇટ બિલ) અને માલિકનું NOC'],
                ['Two or three proposed names', 'બે-ત્રણ સૂચિત નામ'],
                ['Business objects, capital and shareholding / contribution', 'ધંધાનો હેતુ, મૂડી અને શેરહોલ્ડિંગ / ફાળો'],
            ], null],
        ];
    }
}
