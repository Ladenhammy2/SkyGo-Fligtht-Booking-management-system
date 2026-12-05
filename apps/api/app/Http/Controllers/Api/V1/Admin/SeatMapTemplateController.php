<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fleet\Enums\SeatMapTemplateStatus;
use App\Domain\Fleet\Services\SeatMapValidator;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSeatMapTemplateRequest;
use App\Http\Requests\UpdateSeatMapSeatsRequest;
use App\Http\Requests\UpdateSeatMapTemplateRequest;
use App\Http\Resources\SeatMapTemplateResource;
use App\Models\SeatMapTemplate;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SeatMapTemplateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $templates = SeatMapTemplate::query()
            ->with('aircraftType')
            ->withCount('seats')
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('name', 'like', $term);
            })
            ->when($request->filled('aircraft_type_id'), fn ($q) => $q->where('aircraft_type_id', $request->query('aircraft_type_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->orderBy('aircraft_type_id')->orderByDesc('version')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return SeatMapTemplateResource::collection($templates)->response();
    }

    public function store(StoreSeatMapTemplateRequest $request, SeatMapValidator $validator): JsonResponse
    {
        $data = $request->validated();
        $seats = $data['seats'] ?? [];
        unset($data['seats']);

        if ($seats !== [] && ($errors = $validator->validate($seats)) !== []) {
            return $this->invalid($errors);
        }

        $template = DB::transaction(function () use ($data, $seats, $request): SeatMapTemplate {
            $template = SeatMapTemplate::query()->create([
                ...$data,
                'version' => (int) SeatMapTemplate::query()
                    ->where('aircraft_type_id', $data['aircraft_type_id'])
                    ->where('company_id', app(CompanyContext::class)->companyId())
                    ->max('version') + 1,
                'status' => SeatMapTemplateStatus::Draft,
                'created_by' => $request->user()?->id,
            ]);
            if ($seats !== []) {
                $template->seats()->createMany($seats);
            }

            return $template;
        });

        $template->load(['aircraftType', 'seats']);

        return (new SeatMapTemplateResource($template))->response()->setStatusCode(201);
    }

    public function show(SeatMapTemplate $seatMapTemplate): JsonResponse
    {
        $seatMapTemplate->load(['aircraftType', 'seats']);

        return (new SeatMapTemplateResource($seatMapTemplate))->response();
    }

    public function update(UpdateSeatMapTemplateRequest $request, SeatMapTemplate $seatMapTemplate): JsonResponse
    {
        if ($resp = $this->ensureEditable($seatMapTemplate)) {
            return $resp;
        }
        $seatMapTemplate->update($request->validated());
        $seatMapTemplate->load(['aircraftType', 'seats']);

        return (new SeatMapTemplateResource($seatMapTemplate))->response();
    }

    /**
     * Replace the full seat grid (designer save). Draft + not-in-use only.
     */
    public function updateSeats(UpdateSeatMapSeatsRequest $request, SeatMapTemplate $seatMapTemplate, SeatMapValidator $validator): JsonResponse
    {
        if ($resp = $this->ensureEditable($seatMapTemplate)) {
            return $resp;
        }

        $seats = $request->validated()['seats'];
        if (($errors = $validator->validate($seats)) !== []) {
            return $this->invalid($errors);
        }

        DB::transaction(function () use ($seatMapTemplate, $seats): void {
            $seatMapTemplate->seats()->delete();
            $seatMapTemplate->seats()->createMany($seats);
        });
        $seatMapTemplate->load(['aircraftType', 'seats']);

        return (new SeatMapTemplateResource($seatMapTemplate))->response();
    }

    /**
     * Clone into a new draft version (version = max+1 for this type+scope).
     * This is "Reconfigure": editing a live layout never mutates it.
     */
    public function clone(SeatMapTemplate $seatMapTemplate, Request $request): JsonResponse
    {
        $copy = DB::transaction(function () use ($seatMapTemplate): SeatMapTemplate {
            $next = (int) SeatMapTemplate::query()
                ->where('aircraft_type_id', $seatMapTemplate->aircraft_type_id)
                ->where('company_id', $seatMapTemplate->company_id)
                ->max('version') + 1;

            $clone = $seatMapTemplate->replicate(['status', 'version', 'created_by', 'scope_key']);
            $clone->version = max(1, $next);
            $clone->status = SeatMapTemplateStatus::Draft;
            $clone->name = $seatMapTemplate->name.' v'.$next;
            $clone->push();

            $seatMapTemplate->load('seats');
            $clone->seats()->createMany(
                $seatMapTemplate->seats->map(fn ($s) => $s->only([
                    'row_number', 'column_index', 'seat_letter', 'kind', 'cabin',
                    'seat_type', 'is_exit', 'is_accessible', 'is_bassinet',
                    'is_unavailable', 'block_label',
                ]))->all(),
            );

            return $clone;
        });

        $copy->load(['aircraftType', 'seats']);

        return (new SeatMapTemplateResource($copy))->response()->setStatusCode(201);
    }

    /**
     * Activate a validated draft so aircraft can be assigned to it.
     */
    public function activate(SeatMapTemplate $seatMapTemplate, SeatMapValidator $validator): JsonResponse
    {
        if ($seatMapTemplate->status === SeatMapTemplateStatus::Active) {
            return (new SeatMapTemplateResource($seatMapTemplate))->response();
        }
        if ($seatMapTemplate->status === SeatMapTemplateStatus::Archived) {
            return response()->json([
                'error' => ['code' => 'TEMPLATE_ARCHIVED', 'message' => 'Archived templates cannot be reactivated.'],
            ], 422);
        }

        $seatMapTemplate->load('seats');
        $errors = $validator->validate(
            $seatMapTemplate->seats->map(fn ($s) => [
                'row_number' => $s->row_number,
                'column_index' => $s->column_index,
                'seat_letter' => $s->seat_letter,
                'kind' => $s->kind->value,
                'cabin' => $s->cabin?->value,
                'seat_type' => $s->seat_type?->value,
                'is_exit' => $s->is_exit,
                'is_accessible' => $s->is_accessible,
                'is_bassinet' => $s->is_bassinet,
                'is_unavailable' => $s->is_unavailable,
                'block_label' => $s->block_label,
            ])->all(),
        );
        if ($errors !== []) {
            return $this->invalid($errors);
        }

        $seatMapTemplate->update(['status' => SeatMapTemplateStatus::Active]);
        $seatMapTemplate->load('aircraftType');

        return (new SeatMapTemplateResource($seatMapTemplate))->response();
    }

    public function destroy(SeatMapTemplate $seatMapTemplate): JsonResponse
    {
        if ($seatMapTemplate->isInUse()) {
            return response()->json([
                'error' => [
                    'code' => 'TEMPLATE_IN_USE',
                    'message' => 'Seat map template is assigned to aircraft and cannot be deleted.',
                ],
            ], 422);
        }
        $seatMapTemplate->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    private function ensureEditable(SeatMapTemplate $template): ?JsonResponse
    {
        if ($template->isInUse()) {
            return response()->json([
                'error' => [
                    'code' => 'TEMPLATE_IN_USE',
                    'message' => 'Template is assigned to aircraft — clone it to a new version to make changes.',
                ],
            ], 422);
        }
        if ($template->status === SeatMapTemplateStatus::Active) {
            return response()->json([
                'error' => [
                    'code' => 'TEMPLATE_ACTIVE',
                    'message' => 'Active templates are immutable — clone to a new draft version to edit.',
                ],
            ], 422);
        }

        return null;
    }

    /** @param list<string> $errors */
    private function invalid(array $errors): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => 'SEAT_MAP_INVALID',
                'message' => 'Seat map failed validation.',
                'details' => ['errors' => $errors],
            ],
        ], 422);
    }
}
