<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Fleet\Enums\SeatMapTemplateStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAircraftRequest;
use App\Http\Requests\UpdateAircraftRequest;
use App\Http\Resources\AircraftResource;
use App\Models\Aircraft;
use App\Models\SeatMapTemplate;
use App\Support\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AircraftController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $aircraft = Aircraft::query()
            ->with(['aircraftType', 'baseAirport'])
            ->when($request->filled('search'), function ($q) use ($request): void {
                $term = '%'.(string) $request->query('search').'%';
                $q->where('registration', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('operator', 'like', $term);
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('aircraft_type_id'), fn ($q) => $q->where('aircraft_type_id', $request->query('aircraft_type_id')))
            ->orderBy('registration')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return AircraftResource::collection($aircraft)->response();
    }

    public function store(StoreAircraftRequest $request): JsonResponse
    {
        if (app(CompanyContext::class)->companyId() === null) {
            return response()->json([
                'error' => [
                    'code' => 'SELECT_COMPANY',
                    'message' => 'Select a company (X-Company-Id) to create aircraft.',
                ],
            ], 422);
        }

        $data = $request->validated();
        $data['registration'] = strtoupper($data['registration']);

        $tplId = isset($data['seat_map_template_id']) ? (int) $data['seat_map_template_id'] : null;
        if ($resp = $this->validateTemplateAssignment($tplId, (int) $data['aircraft_type_id'])) {
            return $resp;
        }

        $aircraft = Aircraft::query()->create($data);
        $aircraft->refresh();
        $aircraft->load(['aircraftType', 'baseAirport', 'seatMapTemplate.seats']);

        return (new AircraftResource($aircraft))->response()->setStatusCode(201);
    }

    public function show(Aircraft $aircraft): JsonResponse
    {
        $aircraft->load(['aircraftType', 'baseAirport', 'seatMapTemplate.seats']);

        return (new AircraftResource($aircraft))->response();
    }

    public function update(UpdateAircraftRequest $request, Aircraft $aircraft): JsonResponse
    {
        $data = $request->validated();
        if (isset($data['registration'])) {
            $data['registration'] = strtoupper($data['registration']);
        }

        $tplId = array_key_exists('seat_map_template_id', $data) && $data['seat_map_template_id'] !== null
            ? (int) $data['seat_map_template_id']
            : $aircraft->seat_map_template_id;
        $typeId = (int) ($data['aircraft_type_id'] ?? $aircraft->aircraft_type_id);

        if ($resp = $this->validateTemplateAssignment($tplId, $typeId)) {
            return $resp;
        }

        $aircraft->update($data);
        $aircraft->load(['aircraftType', 'baseAirport', 'seatMapTemplate.seats']);

        return (new AircraftResource($aircraft))->response();
    }

    public function destroy(Aircraft $aircraft): JsonResponse
    {
        $aircraft->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * The assigned seat-map template must match the aircraft type and be
     * active — a draft or foreign-type template is rejected.
     */
    private function validateTemplateAssignment(?int $templateId, int $aircraftTypeId): ?JsonResponse
    {
        if ($templateId === null) {
            return null;
        }
        $template = SeatMapTemplate::query()->find($templateId);
        if ($template === null) {
            return null; // exists rule already covers this
        }
        $error = function (string $code, string $message): JsonResponse {
            return response()->json([
                'error' => [
                    'code' => $code,
                    'message' => $message,
                    'details' => ['fields' => ['seat_map_template_id' => [$message]]],
                ],
            ], 422);
        };
        if ($template->aircraft_type_id !== $aircraftTypeId) {
            return $error('TEMPLATE_TYPE_MISMATCH', 'Template belongs to a different aircraft type.');
        }
        if ($template->status !== SeatMapTemplateStatus::Active) {
            return $error('TEMPLATE_NOT_ACTIVE', 'Only active seat map templates can be assigned to aircraft.');
        }

        return null;
    }
}
