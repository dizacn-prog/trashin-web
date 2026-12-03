<?php
declare(strict_types=1);

/**
 * Same business rules as the Pi's transaction_service.py, now run on the server.
 *
 * $category : row from waste_categories
 * $in       : decoded JSON from the kiosk
 * $rate     : the owner's active rate row for this category (or null)
 *
 * Returns the fields to store. Throws InvalidArgumentException on bad input.
 */
function build_transaction(array $category, array $in, ?array $rate): array
{
    $method = $category['valuation_method'];

    $status = (string) ($in['measurement_status'] ?? 'verified');
    if (!in_array($status, ['verified', 'provisional', 'unavailable'], true)) {
        throw new InvalidArgumentException('Invalid measurement_status.');
    }

    $quantity = null;
    $unit = null;
    $before = $after = $measured = null;
    $value = null;
    $usedRate = null;

    if ($method === 'PerKg') {
        $unit = 'kg';

        $wb = $in['weight_before'] ?? null;
        $wa = $in['weight_after'] ?? null;

        if ($status === 'unavailable' || !is_numeric($wb) || !is_numeric($wa)) {
            $status = 'unavailable';
        } else {
            $b = (float) $wb;
            $a = (float) $wa;
            $diff = round($a - $b, 3);

            $bad = !is_finite($b) || !is_finite($a)
                || ($status === 'verified' && ($b < 0 || $a < 0))
                || $diff <= 0
                || $diff >= 3.0;

            if ($bad) {
                // A bad reading must not cancel a sort that really happened.
                $status = 'unavailable';
            } else {
                $before = $b;
                $after = $a;
                $measured = $diff;
                $quantity = $diff;
            }
        }
    } elseif ($method === 'PerPiece') {
        $count = $in['bottle_count'] ?? null;
        if (!is_numeric($count) || (float) $count <= 0 || floor((float) $count) != (float) $count) {
            throw new InvalidArgumentException('bottle_count must be a positive whole number.');
        }
        $unit = 'piece';
        $quantity = (float) $count;
    } else {
        $unit = 'item';
        $quantity = 1.0;
    }

    // Peso value
    if (in_array($method, ['PerKg', 'PerPiece'], true) && $quantity !== null && $rate !== null) {
        $amount = (float) $rate['rate_amount'];
        if ($amount > 0 && $rate['unit'] === $unit) {
            $value = round($quantity * $amount, 2, PHP_ROUND_HALF_UP);
            $usedRate = (int) $rate['rate_id'];
        }
    }

    // Message
    if ($method === 'PerKg') {
        $message = match ($status) {
            'unavailable' => 'Sorted successfully. Weight measurement unavailable. Estimated value not calculated.',
            'provisional' => 'Sorted successfully. Weight measurement is provisional; installed-bin calibration is pending.',
            default       => 'Sorted successfully. Weight recorded.',
        };
    } elseif ($method === 'PerPiece') {
        $message = 'Sorting completed successfully. Glass bottle counted by software.';
    } else {
        $message = 'Sorted successfully. No monetary valuation applicable.';
    }

    if (in_array($method, ['PerKg', 'PerPiece'], true) && $quantity !== null && $value === null) {
        $message .= ' Estimated value unavailable because no valid active rate was applied.';
    }

    return [
        'quantity'           => $quantity,
        'unit'               => $unit,
        'estimated_value'    => $value,
        'rate_id'            => $usedRate,
        'weight_before'      => $before,
        'weight_after'       => $after,
        'measured_weight'    => $measured,
        'measurement_status' => $status,
        'status_message'     => $message,
    ];
}
