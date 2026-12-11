<?php

$sql = "SELECT " . implode(",", array_values($columns)) . " , approve_update, approve_delete, broadcast.`status` 
        FROM broadcast, ms_broadcast_opens opens, ms_broadcast_recipient recipient 
		WHERE broadcast.`type` = opens.`id` AND broadcast.`recipient` = recipient.`id` AND broadcast.from_cms = 1 ";
if (!empty($query)) {
    $sql .= " AND " . implode(" AND ", $query);
}
$sql .= " ORDER BY $columns2[$order] $dir LIMIT $start, $length";

$stmt->execute($sql);
$stmt->bind_result($recordsFiltered);
$stmt->fetch();
$stmt->free_result();