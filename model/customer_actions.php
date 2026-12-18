<?php
header('Content-Type: application/json');
require 'Database.php';
session_start();

if (isset($_POST['action'])) {
    $action = $_POST['action'];

    // --- FETCH ACTIVE CUSTOMERS (for DataTable) ---
    if ($action === 'fetch') {
        try {
            $stmt = $db->conn->prepare("SELECT * FROM `customers_tbl` WHERE `status` = 'active' ORDER BY `fullname`");
            $stmt->execute();
            $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $customers]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // --- FETCH INACTIVE CUSTOMERS (for DataTable) ---
    if ($action === 'fetch_inactive') {
        try {
            $stmt = $db->conn->prepare("SELECT * FROM `customers_tbl` WHERE `status` = 'inactive' ORDER BY `fullname`");
            $stmt->execute();
            $customers = $stmt->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['status' => 'success', 'data' => $customers]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // --- ADD CUSTOMER ---
    if ($action === 'add') {
        $fullname   = trim($_POST['fname'] ?? '');
        $email      = trim($_POST['email'] ?? '');
        $phone      = trim($_POST['phone'] ?? null);
        $address    = trim($_POST['address'] ?? '');
        $password   = password_hash('password123', PASSWORD_DEFAULT);
        $created_by = $_SESSION['userID'] ?? 'Admin';

        if (empty($fullname) /*|| empty($phone)*/ ) {
            echo json_encode(['status' => 'error', 'message' => 'Please fill in all required fields.']);
            exit;
        }

        try {
            // 1. Check email only if provided
            if (!empty($email)) {
                $checkEmail = $db->conn->prepare("SELECT * FROM `customers_tbl` WHERE `email` = ?");
                $checkEmail->execute([$email]);
                if ($checkEmail->rowCount() > 0) {
                    echo json_encode(['status' => 'error', 'field' => 'email', 'message' => 'Email address already exists!']);
                    exit;
                }
            }

            // 2. Check phone
            $phone = trim((string)($phone ?? ''));
            $phone = $phone === '' ? null : $phone;

            if ($phone !== null) {
                $checkPhone = $db->conn->prepare("SELECT 1 FROM `customers_tbl` WHERE `phone` = ? LIMIT 1");
                $checkPhone->execute([$phone]);

                if ($checkPhone->rowCount() > 0) {
                    echo json_encode([
                        'status' => 'error',
                        'field' => 'phone',
                        'message' => 'Phone number already exists!'
                    ]);
                    exit;
                }
            }


            $emailToStore = !empty($email) ? $email : null;

            $stmt = $db->conn->prepare("INSERT INTO `customers_tbl` (`fullname`, `phone`, `email`, `password`, `address`, `created_by`, `status`) VALUES (?, ?, ?, ?, ?, ?, 'active')");
            $stmt->execute([$fullname, $phone, $emailToStore, $password, $address, $created_by]);

            echo json_encode(['status' => 'success', 'message' => 'Customer added successfully!']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }

    // --- EDIT CUSTOMER ---
    if ($action === 'edit') {
        $id       = intval($_POST['userID'] ?? 0);
        $fullname = trim($_POST['fname'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $address  = trim($_POST['address'] ?? '');

        if ($id <= 0 || empty($fullname) || empty($phone)) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid data provided.']);
            exit;
        }

        try {
            // 1. Check email against other customers, only if provided
            if (!empty($email)) {
                $checkEmail = $db->conn->prepare("SELECT * FROM `customers_tbl` WHERE `email` = ? AND `id` != ?");
                $checkEmail->execute([$email, $id]);
                if ($checkEmail->rowCount() > 0) {
                    echo json_encode(['status' => 'error', 'field' => 'email', 'message' => 'Email is already used by another customer!']);
                    exit;
                }
            }

            // 2. Check phone against other customers
            $checkPhone = $db->conn->prepare("SELECT * FROM `customers_tbl` WHERE `phone` = ? AND `id` != ?");
            $checkPhone->execute([$phone, $id]);
            if ($checkPhone->rowCount() > 0) {
                echo json_encode(['status' => 'error', 'field' => 'phone', 'message' => 'Phone number is already used by another customer!']);
                exit;
            }

            $emailToStore = !empty($email) ? $email : null;

            $stmt = $db->conn->prepare("UPDATE `customers_tbl` SET `fullname` = ?, `phone` = ?, `email` = ?, `address` = ? WHERE `id` = ?");
            $stmt->execute([$fullname, $phone, $emailToStore, $address, $id]);

            echo json_encode(['status' => 'success', 'message' => 'Customer updated successfully!']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }

    // --- DEACTIVATE CUSTOMER ---
    if ($action === 'deactivate') {
        $id = intval($_POST['id'] ?? 0);

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid customer.']);
            exit;
        }

        try {
            $stmt = $db->conn->prepare("UPDATE `customers_tbl` SET `status` = 'inactive' WHERE `id` = ?");
            $stmt->execute([$id]);

            echo json_encode(['status' => 'success', 'message' => 'Customer deactivated.']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }

    // --- ACTIVATE CUSTOMER ---
    if ($action === 'activate') {
        $id = intval($_POST['id'] ?? 0);

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Invalid customer.']);
            exit;
        }

        try {
            $stmt = $db->conn->prepare("UPDATE `customers_tbl` SET `status` = 'active' WHERE `id` = ?");
            $stmt->execute([$id]);

            echo json_encode(['status' => 'success', 'message' => 'Customer activated.']);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }
}