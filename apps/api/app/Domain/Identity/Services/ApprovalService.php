<?php

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\ApprovalStatus;
use App\Domain\Identity\Events\ApprovalApproved;
use App\Models\ApprovalRequest;
use App\Models\User;
use App\Support\Audit\AuditWriter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Maker-checker. A privileged-but-risky action is staged as an
 * ApprovalRequest; a *different* user with `approvals.act` approves or
 * rejects it. The approving domain executes the payload on approval —
 * Phase 1 only owns the lifecycle.
 */
class ApprovalService
{
    /** @param array<string, mixed> $payload */
    public function request(
        string $action,
        array $payload,
        User $requester,
        ?Model $subject = null,
    ): ApprovalRequest {
        /** @var ApprovalRequest $request */
        $request = ApprovalRequest::query()->create([
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject !== null ? (string) $subject->getKey() : null,
            'payload' => $payload,
            'requested_by' => $requester->id,
            'status' => ApprovalStatus::Pending,
        ]);

        AuditWriter::record('approval.requested', $request);

        return $request;
    }

    public function approve(ApprovalRequest $request, User $approver): ApprovalRequest
    {
        $this->guardMakerChecker($request, $approver);
        $this->claimResolution($request, [
            'status' => ApprovalStatus::Approved->value,
            'approved_by' => $approver->id,
        ]);
        AuditWriter::record('approval.approved', $request);
        ApprovalApproved::dispatch($request, $approver);

        return $request;
    }

    public function reject(ApprovalRequest $request, User $approver, string $reason): ApprovalRequest
    {
        $this->guardMakerChecker($request, $approver);
        $this->claimResolution($request, [
            'status' => ApprovalStatus::Rejected->value,
            'approved_by' => $approver->id,
            'reason' => $reason,
        ]);
        AuditWriter::record('approval.rejected', $request);

        return $request;
    }

    /** The requester may withdraw their own still-pending request. */
    public function cancel(ApprovalRequest $request, User $requester): ApprovalRequest
    {
        if ($request->requested_by !== $requester->id) {
            throw ValidationException::withMessages([
                'request' => ['Only the requester can cancel this approval request.'],
            ]);
        }

        $this->claimResolution($request, [
            'status' => ApprovalStatus::Cancelled->value,
        ]);
        AuditWriter::record('approval.cancelled', $request);

        return $request;
    }

    /**
     * Atomic pending→resolved claim — the conditional UPDATE decides the
     * single winner; concurrent resolvers get 0 rows affected.
     *
     * @param  array<string, mixed>  $values
     */
    private function claimResolution(ApprovalRequest $request, array $values): void
    {
        $flipped = $request->newQuery()
            ->whereKey($request->getKey())
            ->where('status', ApprovalStatus::Pending->value)
            ->update($values + ['resolved_at' => now('UTC')]);

        if ($flipped === 0) {
            throw ValidationException::withMessages([
                'status' => ['This request has already been resolved.'],
            ]);
        }

        $request->refresh();
    }

    private function guardMakerChecker(ApprovalRequest $request, User $approver): void
    {
        if ($request->requested_by === $approver->id) {
            throw ValidationException::withMessages([
                'approver' => ['Maker-checker: the requester cannot resolve their own request.'],
            ]);
        }
    }
}
