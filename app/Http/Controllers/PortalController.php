<?php

namespace App\Http\Controllers;

use App\Models\DailyLog;
use App\Models\Portal;
use App\Models\Report;
use App\Modules\Companies\Portals;
use App\Modules\Companies\Tenant;
use App\Modules\Records\RecordPdf;
use App\Modules\Reports\BuildReport;
use App\Modules\Reports\Reports;
use App\Modules\Reports\Words;
use App\Support\ApiException;
use App\Support\Files;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** The page of a client. Every address asks for the PIN first. */
class PortalController extends Controller
{
    public function __construct(private Portals $portals) {}

    public function show(Request $request, string $token): Response
    {
        $portal = $this->portals->find($token);
        if ($portal === null) {
            return $this->page('share-gone', [], 404);
        }
        $facts = ['portal' => $portal, 'token' => $token, 'company' => $this->company($portal), 'words' => new Words(app()->getLocale(), app()->getLocale() === 'bn' ? 'bn' : 'en')];

        return $this->portals->isOpen($portal, $request->session()) ? $this->page('portal', $facts + $this->portals->content($portal)) : $this->page('portal-pin', $facts);
    }

    public function open(Request $request, string $token): RedirectResponse|Response
    {
        $portal = $this->portals->find($token);
        if ($portal === null) {
            return $this->page('share-gone', [], 404);
        }
        $why = $this->portals->unlock($portal, (string) $request->validate(['pin' => 'required|string|max:12'])['pin'], $request->session());

        return $why === null ? redirect()->route('portal', $token) : back()->withErrors(['pin' => __("portal.$why")]);
    }

    public function answer(Request $request, string $token, string $request_id): RedirectResponse
    {
        $portal = $this->mine($request, $token);
        $data = $request->validate(['status' => 'required|in:accepted,refused', 'name' => 'required|string|max:120', 'note' => 'nullable|string|max:500']);
        $this->portals->answer($portal, $request_id, $data['status'], $data['name'], $data['note'] ?? null);

        return redirect()->to(route('portal', $token).'#requests')->with('answered', true);
    }

    public function report(Request $request, Reports $reports, Files $files, string $token, string $log_id): HttpResponse
    {
        $portal = $this->mine($request, $token, 'reports');
        $found = DailyLog::query()->with('project')->where('project_id', $portal->project_id)->where('status', 'approved')->find($log_id);
        abort_if($found === null, 404);
        $report = $reports->forLog($found, app()->getLocale() === 'en' ? 'en' : 'bn');
        if ($report->status !== 'ready') {
            dispatch_sync(new BuildReport($report->company_id, $report->id));
            $report = Report::query()->findOrFail($report->id);
        }
        abort_if($report->status !== 'ready', 503);

        return $files->send($report->path, 'application/pdf', $report->file_name);
    }

    public function photo(Request $request, Files $files, string $token, string $photo_id): HttpResponse
    {
        $portal = $this->mine($request, $token, 'photos');
        $found = $this->portals->photos($portal)->find($photo_id);
        abort_if($found === null, 404);

        return $files->send($request->query('size') === 'thumb' ? $found->thumb_path : $found->path, 'image/jpeg');
    }

    public function bill(Request $request, RecordPdf $pdf, string $token, string $bill): Response
    {
        $portal = $this->mine($request, $token, 'bills');
        $found = $this->portals->bills($portal)->with('project')->find($bill);
        abort_if($found === null, 404);
        [$bytes, $name] = $pdf->of($found, app()->getLocale() === 'en' ? 'en' : 'bn');

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"$name\"", 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    public function file(Request $request, Files $files, string $token, string $request_id, string $file_id): HttpResponse
    {
        $found = $this->portals->request($this->mine($request, $token), $request_id)->files->firstWhere('id', $file_id);
        abort_if($found === null, 404);

        return $files->send($found->path, $found->mime, $found->name);
    }

    private function mine(Request $request, string $token, ?string $part = null): Portal
    {
        $portal = $this->portals->find($token);
        if ($portal === null || ! $this->portals->isOpen($portal, $request->session()) || ($part !== null && ! in_array($part, $portal->parts, true))) {
            throw new ApiException('NOT_FOUND');
        }

        return $portal;
    }

    private function company(Portal $portal): string
    {
        $company = app(Tenant::class)->company();
        $profile = $company->profile;

        return (app()->getLocale() === 'en' ? $profile?->name_en ?? $profile?->name_bn : $profile?->name_bn ?? $profile?->name_en) ?? $company->name;
    }

    /** @param array<string, mixed> $data */
    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()->view("public.$view", $data, $status)->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']);
    }
}
