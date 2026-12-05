<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Services;

use App\Domain\Fleet\Enums\CabinClass;
use App\Domain\Fleet\Enums\SeatKind;
use App\Domain\Fleet\Enums\SeatType;

/**
 * Validates a complete seat-map grid (rows × columns) before it is persisted.
 * Each cell is an array: row_number, column_index, seat_letter?, kind
 * (seat|aisle|block), cabin?, seat_type?, is_exit?, is_accessible?,
 * is_bassinet?, is_unavailable?, block_label?.
 */
final class SeatMapValidator
{
    /**
     * @param  iterable<int, array<string, mixed>>  $cells
     * @return list<string> human-readable validation errors (empty = valid)
     */
    public function validate(iterable $cells): array
    {
        $cells = is_array($cells) ? $cells : iterator_to_array($cells);
        $errors = [];

        $seenCells = [];   // "row:col" => true
        $seenSeats = [];   // seat number "12A" => true
        $rowCabin = [];    // row_number => CabinClass
        $rowHasSeat = [];  // row_number => bool
        $rowIsExit = [];   // row_number => bool
        $seatCount = 0;

        foreach ($cells as $i => $cell) {
            $row = (int) ($cell['row_number'] ?? 0);
            $col = (int) ($cell['column_index'] ?? 0);
            $kind = SeatKind::tryFrom((string) ($cell['kind'] ?? ''));
            $letter = $cell['seat_letter'] ?? null;
            $letter = $letter === null ? null : strtoupper((string) $letter);
            $where = "row {$row}, col {$col}";

            if ($row <= 0 || $col <= 0) {
                $errors[] = "Cell #{$i}: row_number and column_index must be positive.";

                continue;
            }

            $key = "{$row}:{$col}";
            if (isset($seenCells[$key])) {
                $errors[] = "Duplicate cell at {$where}.";
            }
            $seenCells[$key] = true;

            if ($kind === null) {
                $errors[] = "Cell {$where}: kind must be seat, aisle or block.";

                continue;
            }

            if ($kind === SeatKind::Seat) {
                if ($letter === null || ! preg_match('/^[A-Z]$/', $letter)) {
                    $errors[] = "Seat {$where}: seat_letter must be a single A–Z letter.";

                    continue;
                }
                $seatNo = "{$row}{$letter}";
                if (isset($seenSeats[$seatNo])) {
                    $errors[] = "Duplicate seat number {$seatNo}.";
                }
                $seenSeats[$seatNo] = true;

                $cabin = CabinClass::tryFrom((string) ($cell['cabin'] ?? ''));
                if ($cabin === null) {
                    $errors[] = "Seat {$seatNo}: cabin must be first, business, premium_economy or economy.";

                    continue;
                }
                if (SeatType::tryFrom((string) ($cell['seat_type'] ?? '')) === null) {
                    $errors[] = "Seat {$seatNo}: invalid seat_type.";

                    continue;
                }

                $seatCount++;
                $rowHasSeat[$row] = true;
                $rowCabin[$row] ??= $cabin;
                if ($rowCabin[$row] !== $cabin) {
                    $errors[] = "Row {$row}: mixed cabins in one row ({$rowCabin[$row]->value} vs {$cabin->value}).";
                }

                if (! empty($cell['is_exit'])) {
                    $rowIsExit[$row] = true;
                }
                if (! empty($cell['is_unavailable']) && ! empty($cell['is_accessible'])) {
                    $errors[] = "Seat {$seatNo}: cannot be both unavailable and accessible.";
                }
            } else {
                if ($letter !== null) {
                    $errors[] = "Cell {$where}: {$kind->value} cells must not have a seat_letter.";
                }
                foreach (['is_exit', 'is_accessible', 'is_bassinet', 'is_unavailable'] as $flag) {
                    if (! empty($cell[$flag])) {
                        $errors[] = "Cell {$where}: {$kind->value} cells cannot have {$flag}.";
                    }
                }
                if ($kind === SeatKind::Block) {
                    $label = strtoupper((string) ($cell['block_label'] ?? ''));
                    if ($label === '' || ! preg_match('/^(LAV|GLY|EXT|GAL|STW|CRW|WARD|BAR|BULK)$/', $label)) {
                        $errors[] = "Cell {$where}: block cells need a label (LAV, GLY, EXT, STW, GAL, BULK…).";
                    }
                }
            }
        }

        if ($seatCount === 0) {
            $errors[] = 'Template must contain at least one seat.';
        }

        // Exit-row rules: no accessible or bassinet seats anywhere on an exit row.
        foreach ($rowIsExit as $row => $isExit) {
            foreach ($cells as $cell) {
                if ((int) ($cell['row_number'] ?? 0) !== $row
                    || ($cell['kind'] ?? null) !== SeatKind::Seat->value) {
                    continue;
                }
                $letter = strtoupper((string) ($cell['seat_letter'] ?? ''));
                if (! empty($cell['is_accessible'])) {
                    $errors[] = "Row {$row}: accessible seat {$row}{$letter} not allowed on an exit row.";
                }
                if (! empty($cell['is_bassinet'])) {
                    $errors[] = "Row {$row}: bassinet seat {$row}{$letter} not allowed on an exit row.";
                }
            }
            if (! ($rowHasSeat[$row] ?? false)) {
                $errors[] = "Row {$row}: flagged as exit but has no seats.";
            }
        }

        // Cabin contiguity: a cabin may not reappear after another cabin
        // (front → back ordering enforced by CabinClass::ordered()).
        $order = array_flip(array_map(
            static fn (CabinClass $c): string => $c->value,
            CabinClass::ordered(),
        ));
        $lastCabinValue = null;
        $revisit = [];
        foreach (array_keys($rowCabin) as $row) {
            $cabinValue = $rowCabin[$row]->value;
            if ($lastCabinValue === null) {
                $lastCabinValue = $cabinValue;

                continue;
            }
            if ($cabinValue === $lastCabinValue) {
                continue;
            }
            if (($order[$cabinValue] ?? 99) < ($order[$lastCabinValue] ?? 0)) {
                $revisit[] = "Row {$row}: cabin {$cabinValue} appears after {$lastCabinValue} — cabins must run front to back without revisiting.";
            }
            $lastCabinValue = $cabinValue;
        }
        $errors = array_merge($errors, $revisit);

        // Seat letters must be unique and in alphabetical order within a row.
        $rowLetters = [];
        foreach ($cells as $cell) {
            if (($cell['kind'] ?? null) !== SeatKind::Seat->value) {
                continue;
            }
            $row = (int) $cell['row_number'];
            $rowLetters[$row][(int) $cell['column_index']] = strtoupper((string) $cell['seat_letter']);
        }
        foreach ($rowLetters as $row => $letters) {
            ksort($letters);
            $list = array_values($letters);
            if (count(array_unique($list)) !== count($list)) {
                $errors[] = "Row {$row}: duplicate seat letters.";
            }
            $sorted = $list;
            sort($sorted, SORT_STRING);
            if ($sorted !== $list) {
                $errors[] = "Row {$row}: seat letters must be in alphabetical order by column (got ".implode(',', $list).').';
            }
        }

        return array_values(array_unique($errors));
    }
}
