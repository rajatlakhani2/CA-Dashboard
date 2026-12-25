<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Tools > Financials from TB. The tool itself runs on the user's laptop, next to Tally; the Tally Helper
 * installs it and keeps it running, and this page shows it.
 */
class TallyHelperController extends Controller
{
    public function show(): View
    {
        abort_unless(config('services.fs_tool.enabled'), 404);

        return view('tools.financials', [
            'toolUrl' => rtrim((string) config('services.fs_tool.url'), '/'),
            'helperUrl' => rtrim((string) config('services.fs_tool.helper_url'), '/'),
            'helperVersion' => $this->package()['version'],
        ]);
    }

    /** The setup file for this site: a .bat holding a readable PowerShell script. */
    public function setup(Request $request): Response
    {
        abort_unless(config('services.fs_tool.enabled'), 404);

        $site = $request->getSchemeAndHttpHost();
        // Only characters a site address can have: it is written into the script.
        abort_unless(preg_match('#^https?://[A-Za-z0-9.-]+(:\d+)?$#', $site) === 1, 400);

        // The helper has no login, so it gets the package through a signed link that expires.
        $package = $site.URL::temporarySignedRoute('tools.tally-helper.package', now()->addDays(2), [], false);

        $script = strtr((string) file_get_contents(resource_path('tally-helper/setup.ps1')), [
            '__SITE__' => $site,
            '__PKG_URL__' => $package,
            '__PKG_SHA__' => $this->package()['sha256'],
        ]);
        $bat = "@echo off\ntitle CA Dashboard Tally Helper setup\nset \"CA_HELPER_SELF=%~f0\"\n"
            ."powershell -NoProfile -ExecutionPolicy Bypass -Command \"\$s=[IO.File]::ReadAllText(\$env:CA_HELPER_SELF);"
            ." iex \$s.Substring(\$s.LastIndexOf('#PS'+'START'))\"\nexit /b\n#PSSTART\n".$script;

        return response(preg_replace('/\r?\n/', "\r\n", $bat), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="CA Dashboard Tally Helper Setup.bat"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function packageFile(): BinaryFileResponse
    {
        abort_unless(config('services.fs_tool.enabled'), 404);

        return response()->file(resource_path('tally-helper/tool.pkg'), ['Content-Type' => 'application/octet-stream']);
    }

    /** @return array{version: string, sha256: string} */
    private function package(): array
    {
        return json_decode((string) file_get_contents(resource_path('tally-helper/version.json')), true, 512, JSON_THROW_ON_ERROR);
    }
}
