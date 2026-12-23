<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppDevice;
use App\Models\Company;
use App\Models\Invitation;
use App\Modules\Companies\Companies;
use App\Modules\Companies\Removal;
use App\Modules\Companies\Team;
use App\Modules\Companies\Tenant;
use App\Modules\Devices\AppSessions;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class CompanyController extends Controller
{
    public function __construct(private Tenant $tenant, private Companies $companies, private Team $team) {}

    public function show(): JsonResponse
    {
        return Api::ok(Resources::company($this->tenant->company(), $this->companies->profile()));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:160', 'name_bn' => 'nullable|string|max:160', 'name_en' => 'nullable|string|max:160', 'address_bn' => 'nullable|string|max:300', 'address_en' => 'nullable|string|max:300', 'phone' => 'nullable|string|max:60', 'email' => 'nullable|email|max:160',
            'color' => ['sometimes', 'required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'report_language' => 'sometimes|required|in:bn,en', 'report_digits' => 'sometimes|required|in:bn,en', 'photo_date_stamp' => 'sometimes|required|boolean', 'footer' => 'nullable|string|max:200',
            'signatories' => 'sometimes|array|max:3', 'signatories.*.slot' => 'required|distinct|in:prepared,checked,approved', 'signatories.*.name' => 'nullable|string|max:120', 'signatories.*.title' => 'nullable|string|max:120', 'lock_version' => 'required|integer',
        ]);
        $this->companies->update($data);

        return $this->show();
    }

    public function setImage(Request $request, string $image): JsonResponse
    {
        $data = $request->validate(['file' => 'required|file|max:4096']);
        $this->companies->setImage($image, $data['file']->getContent());

        return $this->show();
    }

    public function removeImage(string $image): JsonResponse
    {
        $this->companies->removeImage($image);

        return $this->show();
    }

    public function image(string $image, Files $files): Response
    {
        return $files->send($this->companies->imagePath($image) ?? throw new ApiException('NOT_FOUND'), 'image/png');
    }

    public function members(): JsonResponse
    {
        return Api::ok([
            'members' => $this->tenant->company()->users()->get()->map(Resources::member(...))->all(),
            'invitations' => $this->tenant->can('company.manage') ? Invitation::query()->where('expires_at', '>', now())->orderBy('created_at')->get()->map(Resources::invitation(...))->all() : [],
        ]);
    }

    public function invite(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => 'required|email|max:200', 'role' => ['required', Rule::in(array_diff(Company::ROLES, ['owner']))]]);
        [$invitation, $link] = $this->team->invite($data['email'], $data['role']);

        return Api::ok(Resources::invitation($invitation) + ['link' => $link], 201);
    }

    public function cancelInvitation(Invitation $invitation): JsonResponse
    {
        $this->team->cancel($invitation->id);

        return Api::ok();
    }

    public function updateMember(Request $request, string $member): JsonResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in(array_diff(Company::ROLES, ['owner']))], 'can_approve' => 'sometimes|boolean', 'can_money' => 'sometimes|boolean']);

        return Api::ok(Resources::member($this->team->change($member, $data['role'], $data['can_approve'] ?? false, $data['can_money'] ?? false)));
    }

    public function removeMember(string $member): JsonResponse
    {
        $this->team->remove($member);

        return Api::ok();
    }

    /** The owner sees every device. Everyone else sees their own. */
    public function devices(): JsonResponse
    {
        $devices = AppDevice::query()->with('user')->whereNull('signed_out_at')->when(! $this->tenant->can('company.manage'), fn ($query) => $query->where('user_id', $this->tenant->user()->id))->orderByDesc('last_seen_at')->get();

        return Api::ok(['devices' => $devices->map(Resources::device(...))->all()]);
    }

    public function releaseDevice(AppDevice $device, AppSessions $sessions): JsonResponse
    {
        $sessions->release($device);

        return Api::ok();
    }

    public function support(Request $request): JsonResponse
    {
        $data = $request->validate(['hours' => 'required|integer|in:0,24,72,168']);
        $this->companies->allowSupport($data['hours']);

        return $this->show();
    }

    public function requestDeletion(Request $request): JsonResponse
    {
        // The name typed by hand is a last pause before something that cannot be undone.
        $request->validate(['confirm' => ['required', 'string', Rule::in([$this->tenant->company()->name])]]);
        $this->companies->requestDeletion(true);

        return $this->show();
    }

    public function cancelDeletion(Request $request, Removal $removal): JsonResponse
    {
        $this->companies->requestDeletion(false);
        // An account that is to be deleted would take the company with it.
        $removal->request($request->user(), false);

        return $this->show();
    }
}
