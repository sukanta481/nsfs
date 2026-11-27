<?php
/**
 * Delete-safety for the existing CMS screens (staff, cars).
 * OpsDesk tables reference tbl_staff / tbl_car with ON DELETE RESTRICT, so a staff member or car
 * with OpsDesk history cannot be deleted. These helpers let the old delete buttons deactivate
 * such records instead (active_status = 0), and delete normally when there is no history.
 * Works before the OpsDesk migrations too: with no OpsDesk tables there is never any history.
 * Plain mysqli, no OpsDesk bootstrap needed.
 */

/** Number of OpsDesk rows that reference $table.$column = $id (any tbl_ops_* table with a foreign key to it). */
function ops_linked_record_count($conn, $table, $column, $id)
{
    $id = (int)$id;
    $tableEsc = mysqli_real_escape_string($conn, $table);
    $colEsc = mysqli_real_escape_string($conn, $column);
    $refs = @mysqli_query($conn,
        "SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = '$tableEsc' AND REFERENCED_COLUMN_NAME = '$colEsc'
           AND TABLE_NAME LIKE 'tbl\\_ops\\_%'");
    if (!$refs) return 0;
    $total = 0;
    while ($r = mysqli_fetch_assoc($refs)) {
        $t = str_replace('`', '', $r['TABLE_NAME']);
        $c = str_replace('`', '', $r['COLUMN_NAME']);
        $q = @mysqli_query($conn, "SELECT COUNT(*) AS n FROM `$t` WHERE `$c` = $id");
        if ($q) {
            $row = mysqli_fetch_assoc($q);
            $total += (int)$row['n'];
        }
    }
    return $total;
}

/**
 * Delete a row, or deactivate it when OpsDesk history exists.
 * @return array ['ok' => bool, 'deactivated' => bool, 'message' => string]
 */
function ops_safe_delete($conn, $table, $column, $id, $label)
{
    $id = (int)$id;
    $t = str_replace('`', '', $table);
    $c = str_replace('`', '', $column);
    try {
        $n = ops_linked_record_count($conn, $t, $c, $id);
        if ($n > 0) {
            $ok = mysqli_query($conn, "UPDATE `$t` SET active_status = 0 WHERE `$c` = $id");
            return array('ok' => (bool)$ok, 'deactivated' => true,
                'message' => $ok ? $label . ' has OpsDesk records (attendance, salary, trips or ledgers), so it was marked INACTIVE instead of deleted. History is kept.'
                                 : 'Could not deactivate ' . $label . ': ' . mysqli_error($conn));
        }
        $ok = mysqli_query($conn, "DELETE FROM `$t` WHERE `$c` = $id");
        return array('ok' => (bool)$ok, 'deactivated' => false,
            'message' => $ok ? $label . ' deleted successfully!' : 'Error deleting ' . $label . ': ' . mysqli_error($conn));
    } catch (Throwable $e) { // PHP 8.1+ mysqli throws instead of returning false
        return array('ok' => false, 'deactivated' => false, 'message' => 'Could not delete ' . $label . ': ' . $e->getMessage());
    }
}
