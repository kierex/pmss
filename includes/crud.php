<?php
/**
 * Shared helpers for delete actions and record integrity.
 */

/** Count rows for a guard check (returns int). */
function guard_count(PDO $pdo, string $sql, array $params): int {
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int)$st->fetchColumn();
}

/**
 * Small POST form with a confirm() prompt and CSRF token.
 * Used for every delete button so the behaviour is identical across the system.
 */
function delete_form(string $page, int $id, string $confirmMsg, string $label = 'Delete', string $action = 'delete', string $field = 'id'): string {
    $onsubmit = 'return confirm(' . json_encode($confirmMsg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ')';
    return '<form method="POST" action="' . e(BASE_URL . '/' . $page) . '" style="display:inline" onsubmit="' . e($onsubmit) . '">'
        . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '">'
        . '<input type="hidden" name="' . e($field) . '" value="' . $id . '">'
        . '<button type="submit" class="btn-sm btn-sm-danger">' . e($label) . '</button>'
        . '</form>';
}

/**
 * Recalculate a bill's status from its payments (same rules as recording a payment).
 * Used after a payment is deleted so the bill never shows "Paid" with too little money.
 */
function bill_recalc_status(PDO $pdo, int $billId): string {
    $st = $pdo->prepare("SELECT amount, due_date FROM rental_bills WHERE id = ?");
    $st->execute([$billId]);
    $bill = $st->fetch();
    if (!$bill) return '';
    $paid = (float)guard_count_sum($pdo, $billId);
    if ($paid >= (float)$bill['amount']) {
        $status = 'Paid';
    } else {
        $pastDue = $bill['due_date'] < date('Y-m-d');
        $status = $pastDue ? 'Overdue' : ($paid > 0 ? 'Partially Paid' : 'Unpaid');
    }
    $pdo->prepare("UPDATE rental_bills SET status = ? WHERE id = ?")->execute([$status, $billId]);
    return $status;
}

function guard_count_sum(PDO $pdo, int $billId): float {
    $st = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE rental_bill_id = ?");
    $st->execute([$billId]);
    return (float)$st->fetchColumn();
}
