<?php
/*
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
*/
require_once(".." . DIRECTORY_SEPARATOR . "mysqli.php");
require_once(__DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'classes/UserAdmin.php');
require_once(__DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'classes/Permission.php');
require_once(".." . DIRECTORY_SEPARATOR . "functions.php");
require_once(__DIR__ . DIRECTORY_SEPARATOR . '../image_helpers.php');

require_once(__DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'assets/htmlpurifier/HTMLPurifier.auto.php');
$config = HTMLPurifier_Config::createDefault();
$purifier = new HTMLPurifier($config);

$auth = new UserAdmin($mysqli);

$errormsg = "";
$recordsTotal = $recordsFiltered = 0;
$draw = 1;
$list = array();

$token = isset($_POST['token']) ? trim($_POST['token']) : NULL;
$select2 = isset($_REQUEST['select2']) ? intval($_REQUEST['select2']) : 0;
$draw = isset($_REQUEST['draw']) ? intval($_REQUEST['draw']) : 1;  //tambahan bagian ini pastikan selalu diatas sebelum cek akses
$id = isset($_REQUEST['id']) ? intval($_REQUEST['id']) : 0;
$category_id = isset($_POST['category_id']) ? trim($_POST['category_id']) : NULL;


// ============= copy di semua page =======================
$canAccess = json_decode($auth->canAccess(basename(__FILE__), $token, Permission::getNeededPermission(basename(__FILE__)), $_REQUEST, false), true);
if (isset($canAccess["code"]) && $canAccess["code"] != $auth->getSuccessCode()) {
	if (empty($select2)) { // datatables
	  $response['error'] = $canAccess["message"];
	  $response['data'] = [];
	  $response['draw'] = $draw;
	  $response['recordsTotal'] = 0;
	  $response['recordsFiltered'] = 0;
	} else {
		if (!empty($id)) {
			$response["message"] = $canAccess["message"];
		} else {
			$response["results"] = [];
			$response["pagination"] = array("more" => false);
		}
	}
// ============= copy di semua page =======================
} else {

$start = isset($_REQUEST['start']) ? intval($_REQUEST['start']) : 0;
$length = isset($_REQUEST['length']) ? intval($_REQUEST['length']) : 25;
$search = isset($_REQUEST['search']['value']) ? trim($_REQUEST['search']['value']) : "";
$order = isset($_REQUEST['order'][0]['column']) ? intval($_REQUEST['order'][0]['column']) : 0;
$dir = isset($_REQUEST['order'][0]['dir']) ? trim($_REQUEST['order'][0]['dir']) : "ASC";  //tambahan ini
$popover = isset($_REQUEST['popover']) ? intval($_REQUEST['popover']) : 0;

$start_date = isset($_REQUEST['period1']) ? trim($_REQUEST['period1']) : NULL;
$end_date = isset($_REQUEST['period2']) ? trim($_REQUEST['period2']) : "";
$filter_all = isset($_REQUEST['filter_all']) ? intval($_REQUEST['filter_all']) : 1;
$filter_approve = isset($_REQUEST['filter_approve']) ? intval($_REQUEST['filter_approve']) : 0;


	if (empty($select2)) { 
		$columns = array(
			0 => "ar.id", 
			1 => "ar.`subject`",
			2 => "ar.`content`", 
			3 => "ar.`image_thumbnail`",
			4 => "ar.`image`", 
			5 => "COALESCE(arc.name, 'N/A') AS category",
			6 => "ar.start_date",
			7 => "ar.end_date",
			8 => "ar.article_date",
			9 => "CASE 
			WHEN ar.approve_delete = 1 THEN 'Waiting " . ucfirst(Permission::ACTION_DELETE) . " Approval' 
			WHEN ar.approve_update = 1 THEN 'Waiting " . ucfirst(Permission::ACTION_UPDATE) . " Approval' 
			WHEN ar.`status` = 1 THEN 'Active' 
			WHEN (ar.`status` = -1 AND ar.approve_update = 3) THEN 'Rejected' 
			WHEN (ar.`status` = -1 AND ar.approve_delete = 2) THEN 'Deleted' 
			WHEN ar.`status` = -1 THEN 'Deleted' 
			WHEN ar.approve_update = 3 THEN '" . ucfirst(Permission::ACTION_UPDATE) . " Rejected' 
			WHEN ar.approve_delete = 3 THEN '" . ucfirst(Permission::ACTION_DELETE) . " Rejected' 
			ELSE 'N/A' END  AS `statustext`",
		);

		$columns2 = [];
		foreach ($columns as $col) {
			$pos = stripos($col, " AS ");
			if ($pos !== false)
			  $col = substr($col, 0, $pos);
			$columns2[] = $col;
		}

		//tambahan bagian ini
		$dir = (strtolower($dir) === 'desc') ? 'DESC' : 'ASC';
		if (!isset($columns2[$order])) $order = 0;
		$start = max(0, $start);
		if ($length < 1 || $length > 1000) $length = 25;
		
		 // --- tambahan search pakai placeholder ---
		$filter = "";
		$filterParams = [];
		if ($search !== "") {
			$like  = '%' . addcslashes($search, '%_\\') . '%';
			$parts = [];
			foreach ($columns2 as $col) {
				if ($col != "NULL") {
					$parts[] = "$col LIKE ?";
					$filterParams[] = $like;
				}
			}
			$filter = implode(" OR ", $parts);
		}

		try {
			if (empty($start_date) && empty($end_date)) {
				$sql = "SELECT DATE(NOW()) AS tgl";
				$stmt = $mysqli->prepare($sql);
				$stmt->execute();
				$stmt->bind_result($start_date);
				$stmt->fetch();
				$stmt->free_result();
				$end_date = $start_date;
			}

			$parameters = $query = [];
			//ganti bagian ini
			if (empty($filter_approve)) {
				$parameters[] = $start_date;
				$parameters[] = $end_date;
				$query[] = "(? <= DATE(ar.end_date) AND ? >= DATE(ar.start_date))";
			}

			if (empty($filter_all)) $query[] = "ar.`status` = 1";
				if (!empty($filter_approve)) $query[] = "(ar.approve_delete = 1 OR ar.approve_update = 1)";

			
			// tambahan ganti baru bagian count
			$sql = "SELECT COUNT(ar.id) AS total 
					FROM article ar
					LEFT JOIN article_category arc ON ar.category_id=arc.id";
			if (count($query) > 0) $sql .= " WHERE " . implode(" AND ", $query);
			$stmt = $mysqli->prepare($sql);
			if ($parameters) $stmt->bind_param(str_repeat('s', count($parameters)), ...$parameters);
			$stmt->execute();
			$stmt->bind_result($recordsTotal);
			$stmt->fetch();
			$stmt->close();
			
			//tambahan ganti baru bagian filter
			if ($filter !== "") {
				$query[]    = "($filter)";
				$parameters = array_merge($parameters, $filterParams);

				$sql = "SELECT COUNT(ar.id) AS total 
						FROM article ar
						LEFT JOIN article_category arc ON ar.category_id=arc.id ";
				if (count($query) > 0) $sql .= " WHERE " . implode(" AND ", $query);
				$stmt = $mysqli->prepare($sql);
				$stmt->bind_param(str_repeat('s', count($parameters)), ...$parameters);
				$stmt->execute();
				$stmt->bind_result($recordsFiltered);
				$stmt->fetch();
				$stmt->close();
			} else {
				$recordsFiltered = $recordsTotal;
			}

			
			$sql = "SELECT " . implode(",", array_values($columns)) . " , ar.approve_update, ar.approve_delete, ar.`status` 
					FROM article ar
					LEFT JOIN article_category arc ON ar.category_id=arc.id ";
			if (count($query) > 0) $sql .= " WHERE " . implode(" AND ", $query);
			$sql .= " ORDER BY {$columns2[$order]} $dir LIMIT ?, ?";

			$dataParams = array_merge($parameters, [$start, $length]);
			$types      = str_repeat('s', count($parameters)) . 'ii';

			$stmt = $mysqli->prepare($sql);
			$stmt->bind_param($types, ...$dataParams);
			$stmt->execute();
			$result = $stmt->get_result();

			while ($row = $result->fetch_assoc()) {
				$c = [];
				$approve_update = $approve_delete = $status = $id = 0;
				foreach($row as $key => $val) {
					if ($key == "id")
						$id = $val;
					if ($key == "approve_update")
						$approve_update = $val;
					else if ($key == "approve_delete")
						$approve_delete = $val;
					else if ($key == "status")
						$status = $val;
					else if ($key == "image") {// <-- img new
						$u = img_url('article', (int)$row['id'], $val);
						// URL baru dibuat oleh helper (aman), URL lama dari DB tetap lewat noHTML seperti sebelumnya
						$c[] = preg_match('#^https?://#i', (string)$val) ? noHTML($u) : $u;
					}
					else if ($key == "image_thumbnail") {// <-- img new
						$u2 = img_url('article_thumb', (int)$row['id'], $val);
						// URL baru dibuat oleh helper (aman), URL lama dari DB tetap lewat noHTML seperti sebelumnya
						$c[] = preg_match('#^https?://#i', (string)$val) ? noHTML($u2) : $u2;
					}
					else if (in_array($key, array('content')))
					//$c[] = $val;
					$c[] = $purifier->purify($val);
					else 
					$c[] =noHTML($val);
				}
				$buttons = [];
				if ($status >= 0) {
					if ($auth->hasPermission(Permission::APPROVE_ARTICLE) && ($approve_update == 1 || $approve_delete == 1)) {
						$buttons[] = 
						"<div class='btn-group dropleft'>
							<button type='button' class='btn dropdown-toggle " . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['button-group'] . "' data-bs-toggle='dropdown' aria-haspopup='true'   aria-expanded='false'><i class='ml-2 " . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['icon'] . "'></i></button>
							<div class='dropdown-menu f14'>
								<a class='" . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['button-dropdown'] . "' href='javascript:void(0)' data-key='" . $id . "'>" . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['title'] . "</a>
								<a class='" . Permission::ACTION_TYPE[Permission::ACTION_REJECT]['button-dropdown'] . "' href='javascript:void(0)' data-key='" . $id . "'>" .  Permission::ACTION_TYPE[Permission::ACTION_REJECT]['title'] . "</a>
							</div>
						</div>";
					}

					if ($auth->hasPermission(Permission::UPDATE_ARTICLE))
						$buttons[] = "<button type='button' class='btn " . Permission::ACTION_TYPE[Permission::ACTION_UPDATE]['button'] . "' data-key='" . $id . "' data-toggle='tooltip' data-placement='auto' title='" . Permission::ACTION_TYPE[Permission::ACTION_UPDATE]['title'] . "'><i class='" . Permission::ACTION_TYPE[Permission::ACTION_UPDATE]['icon'] . "'></i></button>";

					if ($auth->hasPermission(Permission::DELETE_ARTICLE)) {
						if ($approve_delete == 1)
							$disabled = "disabled";
						else
							$disabled = "";
						$buttons[] = "<button type='button' class='btn " . Permission::ACTION_TYPE[Permission::ACTION_DELETE]['button'] . "' data-key='" . $id . "' data-toggle='tooltip' data-placement='auto' title='" . Permission::ACTION_TYPE[Permission::ACTION_DELETE]['title'] . "' ". $disabled . "><i class='" . Permission::ACTION_TYPE[Permission::ACTION_DELETE]['icon'] . "'></i></button>";
					}
				}
				$c[] = implode("&nbsp;", $buttons);	
				$list[] = $c;
			}
			$stmt->close(); 	//tambahan ubah ini 	

		} catch (Exception $ex) {
			error_log("solusi list: " . $ex->getMessage());   // detail error hanya di log server
			$errormsg = "Terjadi kesalahan saat mengambil data.";
		}

		if (trim($errormsg) == "") {
			$response['draw'] = $draw;
			$response['recordsTotal'] = $recordsTotal;
			$response['recordsFiltered'] = $recordsFiltered;
			$response['data'] = $list;
		} else {
			$response['error'] = $errormsg;
			$response['draw'] = $draw;
			$response['recordsTotal'] = 0;
			$response['recordsFiltered'] = 0;
			$response['data'] = [];
		}

	} else { // utk dropdown 
		
		if (!empty($category_id)) {
			try {
				$sql = "SELECT `id`, concat (`id` ,' | ', `subject`) FROM article 
						WHERE `status` = 1 AND category_id = ? ORDER BY `subject`";
				$stmt = $mysqli->prepare($sql);
				$stmt->bind_param('s', $category_id);
				$stmt->execute();
				$stmt->bind_result($id, $subject);
				while ($stmt->fetch()) {
					$list[] = array("id" => $id, "text" => noHTML($subject));
				}
				$stmt->free_result();
			} catch (Exception $ex) {
			}
			$response["results"] = $list;
			$response["pagination"] = array("more" => false);
		} 
	}
}

unset($auth);
header("Content-type: application/json; charset=utf-8");
echo json_encode($response, JSON_PARTIAL_OUTPUT_ON_ERROR);