<?php
session_start();
include_once './dbConnect.php';
require_once __DIR__ . '/include/bad_debts_helper.php';

header('Content-Type: application/json');

try {
    if (!isset($_POST['id']) || empty($_POST['id'])) {
        echo json_encode(array('success' => false, 'message' => 'Invalid consulting id'));
        return;
    }

    $consultingId = (int)$_POST['id'];

    $deleteSql = "DELETE FROM consulting WHERE consulting_id = :id";
    $statement = $db->prepare($deleteSql);
    $statement->bindParam(':id', $consultingId);
    $statement->execute();

    aitf_sync_bad_debt_on_consulting_delete($db, $consultingId, $_SESSION['username'] ?? 'staff');

    echo json_encode(array('success' => true));
} catch (Exception $ex) {
    echo json_encode(array('success' => false, 'message' => $ex->getMessage()));
}
