<?php
$id = $_GET['id'];
$name = $_GET['name'];
$sql = "SELECT id FROM users WHERE id = $id and name = $name";
$stmt->execute($sql);
