<?php
require_once __DIR__ . DIRECTORY_SEPARATOR . '../vendor/autoload.php';

use App\Lib\DBConnection;
use App\Lib\Constants;
use App\Lib\Messages;
use App\Lib\Helpers;

require_once(__DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'classes/UserAdmin.php');
require_once(__DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'classes/Permission.php');
require_once(".." . DIRECTORY_SEPARATOR . "functions.php");

$conn = DBConnection::getConnection();
$auth = new UserAdmin($conn);

$errormsg = "";
$recordsTotal = $recordsFiltered = 0;
$draw = 1;
$list = $response = array();

$token = isset($_POST['token']) ? trim($_POST['token']) : null;
$user_admin_id = $auth->getUserId();

// ============= copy di semua page data =======================
$audit_id = 0;
$canAccess = json_decode($auth->canAccess(basename(__FILE__), $token, Permission::getNeededPermission(basename(__FILE__)), $_REQUEST, false), true);
if (isset($canAccess["code"]) && $canAccess["code"] != $auth->getSuccessCode()) {
	$response['error'] = $canAccess["message"];
	$response['data'] = [];
	$response['draw'] = $draw;
	$response['recordsTotal'] = 0;
	$response['recordsFiltered'] = 0;
// ============= copy di semua page data =======================
} else {
	// default parameter jquery DataTables
   	$draw = isset($_REQUEST['draw']) ? intval($_REQUEST['draw']) : 1;
   	$start = isset($_REQUEST['start']) ? intval($_REQUEST['start']) : 0;
   	$length = isset($_REQUEST['length']) ? intval($_REQUEST['length']) : 25;
   	$search = isset($_REQUEST['search']['value']) ? trim($_REQUEST['search']['value']) : "";
   	$order = isset($_REQUEST['order'][0]['column']) ? intval($_REQUEST['order'][0]['column']) : 0;
   	$dir = isset($_REQUEST['order'][0]['dir']) ? trim($_REQUEST['order'][0]['dir']) : "ASC";

    // custom filter
    $start_date = isset($_POST['start_date']) ? trim($_POST['start_date']) : null;
    $end_date = isset($_POST['end_date']) ? trim($_POST['end_date']) : null;
    $broadcast_type = isset($_POST['broadcast_type']) ? trim($_POST['broadcast_type']) : null;
    $broadcast_recipient = isset($_POST['broadcast_recipient']) ? trim($_POST['broadcast_recipient']) : null;
    $filter_all = isset($_REQUEST['filter_all']) ? intval($_REQUEST['filter_all']) : 1;
    $filter_approve = isset($_REQUEST['filter_approve']) ? intval($_REQUEST['filter_approve']) : 0;

	// type : ARTICLE, DETAIL, HOME, SOLUSI
	// recipient : ALL, APP, MEMBER, USER

	// selected columns
	$columns = array(
    	0 => "broadcast.`id`", 
   		1 => "broadcast.`title`",
    	2 => "CASE 
		WHEN broadcast.`type` = 'DETAIL' THEN 
		CONCAT(
		    IF(broadcast.image_url IS NULL, '', 
		        CONCAT('<div id=\"fancybox-dialog-', 
			    broadcast.id, 
			    '\" style=\"display:none;max-width:500px;\">', 
			    '<img src=\"', broadcast.image_url, '\" style=\"max-width: 100%; height: auto; margin-bottom: 10px;\">',
			    '</div><button class=\"btn btn-sm btn-outline-secondary\" data-fancybox=\"dialog\" data-src=\"#fancybox-dialog-',
			    broadcast.id,
                '\"><i class=\"fas fa-image\"></i></button>', ' ')
		), broadcast.`message`) 
		ELSE broadcast.`message` END AS `message`", 
        3 => "opens.name AS `type`",
//        4 => "recipient.name AS `recipienttext`",
		4 => "CASE 
		WHEN broadcast.`recipient` = '" . Constants::RECIPIENT_ALL . "' THEN recipient.`name` 
        WHEN broadcast.`recipient` = '" . Constants::RECIPIENT_USER . "' THEN CONCAT(recipient.`name`, ' <a href=\"javascript:void(0)\" class=\"dtl-rec ms-1\" data-type=\"', broadcast.`recipient`, '\" data-key=\"', broadcast.`id`, '\" ><i class=\"fas fa-search-plus\"></i></a>')
        ELSE CONCAT(recipient.`name`, ' <a href=\"javascript:void(0)\" class=\"dtl-pop ms-1\" tabindex=\"0\" data-type=\"', broadcast.`recipient`, '\" data-key=\"', broadcast.`id`, '\" ><i class=\"fas fa-search-plus\"></i></a>')
        END AS `recipienttext`",
  		5 => "broadcast.`scheduledate`",
    	6 => "CASE 
		WHEN broadcast.approve_delete = 1 THEN 'Waiting " . ucfirst(Permission::ACTION_DELETE) . " Approval' 
       	WHEN broadcast.approve_update = 1 THEN 'Waiting " . ucfirst(Permission::ACTION_UPDATE) . " Approval' 
		WHEN broadcast.`status`  IN (2, 4) THEN 'Sent' 
		WHEN broadcast.`status` = 3 THEN 'On Going'
		WHEN broadcast.`status` = 1 THEN 'In Queue' 
       	WHEN (broadcast.`status` = -1 AND broadcast.approve_update = 3) THEN 'Rejected' 
		WHEN (broadcast.`status` = -1 AND broadcast.approve_delete = 2) THEN 'Deleted' 
		WHEN broadcast.`status` = -1 THEN 'Deleted' 
       	WHEN broadcast.approve_update = 3 THEN '" . ucfirst(Permission::ACTION_UPDATE) . " Rejected' 
		WHEN broadcast.approve_delete = 3 THEN '" . ucfirst(Permission::ACTION_DELETE) . " Rejected' 
		ELSE 'N/A' END  AS `statustext`",
    );

	$columns2 = [];
	foreach ($columns as $col) {
		$pos = stripos($col, " AS ");
		if ($pos !== false) {
			$col = substr($col, 0, $pos);
	  	}
		$columns2[] = $col;
	}

    $search = addslashes($search);
    $filter = "";
    if ($search != "") {
        foreach ($columns2 as $col) {
	    	if ($col != "NULL") {
	          	$filter .= "$col LIKE '%$search%' OR ";
			}
        }
       	$filter = substr($filter, 0, strlen($filter)-4);
		$filter = "( " . $filter . " )";
    }

    try {
		// apply filter
        if (empty($start_date) && empty($end_date)) {
    	  	$sql = "SELECT DATE(NOW()) AS tgl";
          	$stmt = $conn->prepare($sql);
     		$stmt->execute();
      		$stmt->bind_result($start_date);
  	    	$stmt->fetch();
	  	    $stmt->free_result();
   	  		$end_date = $start_date;
  		}
        $parameters = $query = [];
   	    $paramtype = '';

		if (empty($filter_approve)) {
     	  	$paramtype = 'ss';
         	array_push($parameters, $start_date, $end_date);
          	$query[] = "DATE(broadcast.scheduledate) BETWEEN ? AND ?";
		}

        if (empty($filter_all)) {
			$query[] = "broadcast.`status` >= 1";
		}
  		if (!empty($filter_approve)) {
			$query[] = "(broadcast.approve_delete = 1 OR broadcast.approve_update = 1)";
		}

  		if (!empty($broadcast_type)) {
	  		$paramtype .= 's';
		  	$parameters[] = $broadcast_type;
			$query[] = "broadcast.`type` = ?";
  		}

  		if (!empty($broadcast_recipient)) {
	  		$paramtype .= 'i';
		  	$parameters[] = $broadcast_recipient;
			$query[] = "broadcast.recipient = ?";
  		}

      	// count total records
		$sql = "SELECT COUNT(broadcast.id) AS total
        FROM broadcast, ms_broadcast_opens opens, ms_broadcast_recipient recipient 
		WHERE broadcast.`type` = opens.`id` AND broadcast.`recipient` = recipient.`id` AND broadcast.from_cms = 1 ";
        if (!empty($query)) {
			$sql .= " AND " . implode(" AND ", $query);
		}
	  	$stmt = $conn->prepare($sql);
     	 $tmp_parameters = $parameters;
        if (!empty($tmp_parameters)) {
          	if (strnatcmp(phpversion(), '5.3') >= 0) {
            	$bind = array();
            	foreach ($tmp_parameters as $key => $val) {
              		$bind[$key] = &$tmp_parameters[$key];
           	 	}
          	} else {
            	$bind = $tmp_parameters;
         	}
          	array_unshift($bind, $paramtype);
          	call_user_func_array(array($stmt, 'bind_param'), $bind);
        }
		$stmt->execute();
  		$stmt->bind_result($recordsTotal);
	  	$stmt->fetch();
		$stmt->free_result();

		if (!empty($filter)) {
			$query[] = $filter;
		}

  	    // count filtered records by search text
        if (trim($filter) != "") {
    		$sql = "SELECT COUNT(broadcast.id) AS total 
          	FROM broadcast, ms_broadcast_opens opens, ms_broadcast_recipient recipient
			WHERE broadcast.`type` = opens.`id` AND broadcast.`recipient` = recipient.`id` AND broadcast.from_cms = 1 ";
          	if (!empty($query)) {
				$sql .= " AND " . implode(" AND ", $query);
			}
  		  	$stmt = $conn->prepare($sql);
       	  	$tmp_parameters = $parameters;
          	if (!empty($tmp_parameters)) {
            	if (strnatcmp(phpversion(), '5.3') >= 0) {
              		$bind = array();
              		foreach ($tmp_parameters as $key => $val) {
                		$bind[$key] = &$tmp_parameters[$key];
              		}
            	} else {
              		$bind = $tmp_parameters;
            	}
            	array_unshift($bind, $paramtype);
            	call_user_func_array(array($stmt, 'bind_param'), $bind);
          	}
  	  		$stmt->execute();
	  	  	$stmt->bind_result($recordsFiltered);
  	  		$stmt->fetch();
	  	  	$stmt->free_result();
  		} else {
          	$recordsFiltered = $recordsTotal;
		}

		$sql = "SELECT " . implode(",", array_values($columns)) . " , approve_update, approve_delete, broadcast.`status` 
        FROM broadcast, ms_broadcast_opens opens, ms_broadcast_recipient recipient 
		WHERE broadcast.`type` = opens.`id` AND broadcast.`recipient` = recipient.`id` AND broadcast.from_cms = 1 ";
        if (!empty($query)) {
			$sql .= " AND " . implode(" AND ", $query);
		}
        $sql .= " ORDER BY $columns2[$order] $dir LIMIT $start, $length";
		$stmt = $conn->prepare($sql);
     	$tmp_parameters = $parameters;
        if (!empty($tmp_parameters)) {
          	if (strnatcmp(phpversion(), '5.3') >= 0) {
            	$bind = array();
            	foreach ($tmp_parameters as $key => $val) {
              		$bind[$key] = &$tmp_parameters[$key];
            	}
          	} else {
            	$bind = $tmp_parameters;
          	}
          	array_unshift($bind, $paramtype);
          	call_user_func_array(array($stmt, 'bind_param'), $bind);
        }
        $stmt->execute();
        $meta = $stmt->result_metadata();
        while ($f = $meta->fetch_field()) {
          	$results[] = &$row[$f->name];
        }
        call_user_func_array(array($stmt, 'bind_result'), $results);
        while ($stmt->fetch()) {
    	    $c = null;
  			$approve_update = $approve_delete = $status = $id = 0;
          	foreach ($row as $key => $val) {
		  		if ($key == "id") {
			  		$id = $val;
				}
				if ($key == "approve_update") {
  					$approve_update = $val;
				} elseif ($key == "approve_delete") {
		  			$approve_delete = $val;
				} elseif ($key == "status") {
					$status = $val;
				} elseif (in_array($key, array('type', 'recipienttext', 'message'))) {
              		$c[] = $val;
				} else {
              		$c[] = noHTML($val);
				}
          	}
			$buttons = [];
			if ($status >= 0 && $status < 2) { // not sent yet, can be deleted / approved / rejected
    			if ($auth->hasPermission(Permission::APPROVE_BROADCAST) && ($approve_update == 1 || $approve_delete == 1)) {
             		$buttons[] = 
                	"<div class='btn-group dropstart'>
                   		<button type='button' class='btn dropdown-toggle " . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['button-group'] . "' data-bs-toggle='dropdown' aria-expanded='false'><i class='ms-2 " . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['icon'] . "'></i></button>
                   		<ul class='dropdown-menu'>
                     		<li><a class='" . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['button-dropdown'] . "' href='javascript:void(0)' data-key='" . $id . "'>" . Permission::ACTION_TYPE[Permission::ACTION_APPROVE]['title'] . "</a></li>
                     		<li><a class='" . Permission::ACTION_TYPE[Permission::ACTION_REJECT]['button-dropdown'] . "' href='javascript:void(0)' data-key='" . $id . "'>" . Permission::ACTION_TYPE[Permission::ACTION_REJECT]['title'] . "</a></li>
                   		</ul>
                 	</div>";
				}
    			if ($auth->hasPermission(Permission::DELETE_BROADCAST)) {
	    			if ($approve_delete == 1) {
		    			$disabled = "disabled";
			    	} else {
				   		$disabled = "";
					}
  					$buttons[] = "<button type='button' class='btn " . Permission::ACTION_TYPE[Permission::ACTION_DELETE]['button'] . "' data-key='" . $id . "' data-toggle='tooltip' data-placement='auto' title='" . Permission::ACTION_TYPE[Permission::ACTION_DELETE]['title'] . "' ". $disabled . "><i class='" . Permission::ACTION_TYPE[Permission::ACTION_DELETE]['icon'] . "'></i></button>";
				}
			} elseif ($status == 2 && in_array($user_admin_id, array(1, 20, 21))) { // sent, can be resent
				$buttons[] = "<button type='button' class='btn " . Permission::ACTION_TYPE[Permission::ACTION_RESET]['button'] . "' data-key='" . $id . "' data-toggle='tooltip' data-placement='auto' title='Resend'><i class='" . Permission::ACTION_TYPE[Permission::ACTION_RESET]['icon'] . "'></i></button>";
			}
		  	$c[] = implode("&nbsp;", $buttons);	
          	$list[] = $c;
		}
  	  	$stmt->free_result();
  	} catch (Exception $ex) {
		$errormsg = $ex->getMessage();
  	}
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
unset($auth);
header("Content-type: application/json; charset=utf-8");
echo json_encode($response, JSON_PARTIAL_OUTPUT_ON_ERROR);