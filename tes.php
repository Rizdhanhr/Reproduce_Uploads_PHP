<?php
// 1. Inisialisasi koneksi mysqli
$conn = mysqli_connect("localhost", "root", "", "test_db");

// 2. Source: Input dari user
$userId = $_GET['id'];
$userName = $_GET['name'];

// 3. Vulnerability: Variabel masuk langsung ke string query
$query = "SELECT id FROM users WHERE id = $userId AND name = '$userName'";

// 4. Sink: Eksekusi menggunakan mysqli_query
$result = mysqli_query($conn, $query);
