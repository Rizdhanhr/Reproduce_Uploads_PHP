<?php
// 1. Inisialisasi koneksi mysqli
$conn = mysqli_connect("localhost", "root", "", "test_db");

// 2. Source: Input dari user
$username = isset($_REQUEST['username']) ? $_REQUEST['username'] : '';
$id = isset($_REQUEST['id']) ? $_REQUEST['id'] : '';

$draw = isset($_REQUEST['draw']) ? intval($_REQUEST['draw']) : 1;
$start = isset($_REQUEST['start']) ? intval($_REQUEST['start']) : 0;
$length = isset($_REQUEST['length']) ? intval($_REQUEST['length']) : 25;
$search = isset($_REQUEST['search']['value']) ? trim($_REQUEST['search']['value']) : "";
$order = isset($_REQUEST['order'][0]['column']) ? intval($_REQUEST['order'][0]['column']) : 0;
$dir = isset($_REQUEST['order'][0]['dir']) ? trim($_REQUEST['order'][0]['dir']) : "ASC";




// 3. Vulnerability: Variabel masuk langsung ke string query
$query = "SELECT id FROM users";
$query .= " WHERE username = '$username' AND id = '$id'";



// 4. Sink: Eksekusi menggunakan mysqli_query
$result = mysqli_query($conn, $query);
