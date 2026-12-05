<?php

namespace App\Http\Resources;

use App\Models\ApprovalRequest;
use Illuminate\Http\Request;

/** @mixin ApprovalRequest */
class ApprovalRequestResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'branch_id' => $this->branch_id,
            'action' => $this->action,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'payload' => $this->payload,
            'status' => $this->status->value,
            'requested_by' => $this->requested_by,
            'requester' => $this->whenLoaded('requester'),
            'approved_by' => $this->approved_by,
            'approver' => $this->whenLoaded('approver'),
            'reason' => $this->reason,
            'resolved_at' => $this->resolved_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
