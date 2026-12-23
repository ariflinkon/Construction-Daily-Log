<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Modules\Ai\Papers;
use App\Modules\Records\BoqFile;
use App\Modules\Records\Templates;
use App\Support\Api;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Things that save typing: ready plans, a BOQ out of Excel, and a receipt out of a photo. */
class ToolController extends Controller
{
    public function templates(): JsonResponse
    {
        return Api::ok(Templates::names());
    }

    public function applyTemplate(Request $request, Project $project, Templates $templates): JsonResponse
    {
        $data = $request->validate(['template' => 'required|string|max:24', 'starts' => 'required|date_format:Y-m-d']);

        return Api::ok(['made' => $templates->apply($project, $data['template'], $data['starts'])], 201);
    }

    /** Shows the file, and which column seems to be what. Nothing is kept. */
    public function readBoq(Request $request, BoqFile $boq): JsonResponse
    {
        $file = $request->validate(['file' => 'required|file|max:5120'])['file'];

        return Api::ok($boq->read($file->getRealPath(), $file->getClientOriginalName()));
    }

    public function importBoq(Request $request, Project $project, BoqFile $boq): JsonResponse
    {
        $data = $request->validate(['rows' => 'required|array|min:1|max:500', 'rows.*' => 'array']);

        return Api::ok(['made' => $boq->keep($project, $data['rows'])], 201);
    }

    /** Reads a receipt or a delivery note. A person sees everything before it is saved. */
    public function readPaper(Request $request, Papers $papers): JsonResponse
    {
        $data = $request->validate(['kind' => 'required|in:expense,grn', 'file' => 'required|file|max:12288']);

        return Api::ok($papers->read($data['kind'], $data['file']->getContent()));
    }
}
