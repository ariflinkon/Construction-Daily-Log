<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Export;
use App\Modules\Companies\Exports;
use App\Modules\Companies\Tenant;
use App\Support\Api;
use App\Support\ApiException;
use App\Support\Files;
use App\Support\Resources;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/** Everything a company has, as ZIP files. Only the owner, and always, with or without a running plan. */
class ExportController extends Controller
{
    public function __construct(private Tenant $tenant, private Exports $exports) {}

    public function index(): JsonResponse
    {
        $this->tenant->authorize('company.manage');

        return Api::ok(['exports' => Export::query()->latest()->limit(10)->get()->map(Resources::export(...))->all()]);
    }

    public function store(): JsonResponse
    {
        return Api::ok(Resources::export($this->exports->start()), 201);
    }

    public function file(Export $export, int $number, Files $files): Response
    {
        $this->tenant->authorize('company.manage');

        return self::send($files, $export, $number);
    }

    public static function send(Files $files, Export $export, int $number): Response
    {
        $file = $export->files[$number - 1] ?? throw new ApiException('NOT_FOUND');

        return $files->send($file['path'], 'application/zip', $file['name'], false);
    }
}
