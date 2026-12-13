<?php

namespace App\Services\Lic;

use App\Models\LicImport;
use App\Models\Setting;

/** Reads new LIC commission bill mails (and policy-allotment mails) from the agent's Gmail. */
class LicGmailSync
{
    public const BILL_QUERY = 'from:automailer.sdc@licindia.com subject:"Commission Bill"';
    public const ALLOT_QUERY = 'from:info@licindia.com subject:allotted';

    public function __construct(private LicImporter $importer) {}

    /** @return array{ok: bool, imported: int, duplicate: int, failed: int, message: string} */
    public function run(int $maxMessages = 120, ?LicGmailClient $client = null): array
    {
        $stats = ['ok' => false, 'imported' => 0, 'duplicate' => 0, 'failed' => 0, 'message' => ''];
        if (! $client && ! LicSettings::gmailReady()) {
            $stats['message'] = 'Gmail is not set up (LIC → Settings).';

            return $stats;
        }
        $user = LicSettings::get('lic_gmail_user');
        $client ??= new LicGmailClient($user, LicSettings::appPassword());

        try {
            $client->connect();
            $done = 0;
            foreach ($client->search(self::BILL_QUERY) as $uid) {
                $ref = 'gmail:'.strtolower($user).':'.$uid;
                if (LicImporter::seen('gmail', $ref)) {
                    continue;
                }
                if ($done++ >= $maxMessages) {
                    $stats['message'] = 'More mails are waiting – they will be read on the next sync.';
                    break;
                }
                $msg = $client->message($uid);
                if (! $msg['pdfs']) {
                    LicImport::create(['source' => 'gmail', 'ref' => $ref, 'status' => 'skipped', 'message' => 'No PDF in “'.$msg['subject'].'”.']);

                    continue;
                }
                foreach ($msg['pdfs'] as $i => $pdf) {
                    $res = $this->importer->importPdf($pdf['data'], $pdf['name'], 'gmail', $ref.($i ? '#'.$i : ''));
                    $stats[$res['status']] = ($stats[$res['status']] ?? 0) + 1;
                }
            }
            foreach ($client->search(self::ALLOT_QUERY) as $uid) {
                $ref = 'gmail-allot:'.strtolower($user).':'.$uid;
                if (LicImporter::seen('gmail', $ref)) {
                    continue;
                }
                $subject = $client->subject($uid);
                $this->importer->applyAllotmentSubject($subject);
                LicImport::create(['source' => 'gmail', 'ref' => $ref, 'status' => 'skipped', 'message' => mb_substr('Plan name: '.$subject, 0, 500)]);
            }
            $client->close();
            $this->importer->finish();
            $stats['ok'] = true;
            $stats['message'] = trim("Read Gmail: {$stats['imported']} new bill(s), {$stats['duplicate']} already saved, {$stats['failed']} could not be read. ".$stats['message']);
        } catch (\Throwable $e) {
            $client->close();
            $this->importer->finish();
            $stats['message'] = $e->getMessage();
        }

        Setting::set('lic_last_sync_at', now()->toIso8601String());
        Setting::set('lic_last_sync_message', mb_substr($stats['message'], 0, 400));

        return $stats;
    }
}
