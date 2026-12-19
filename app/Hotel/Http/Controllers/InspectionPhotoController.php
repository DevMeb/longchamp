<?php

namespace App\Hotel\Http\Controllers;

use App\Documents\Models\Document;
use App\Hotel\Actions\AddInspectionPhoto;
use App\Hotel\Actions\RemoveInspectionPhoto;
use App\Hotel\Http\Requests\InspectionRequest;
use App\Hotel\Models\Inspection;
use App\Hotel\Models\InspectionItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class InspectionPhotoController
{
    public function store(InspectionRequest $request, Inspection $inspection, InspectionItem $item, AddInspectionPhoto $addInspectionPhoto): JsonResponse
    {
        return response()->json(['id' => $addInspectionPhoto->handle($item, (string) $request->file('photo')?->get(), (string) $request->validated('cle'))->id], 201);
    }

    public function destroy(Inspection $inspection, Document $document, RemoveInspectionPhoto $removeInspectionPhoto): Response
    {
        Gate::authorize('update', $inspection);
        $removeInspectionPhoto->handle($inspection, $inspection->photos()->findOrFail($document->id));

        return response()->noContent();
    }
}
