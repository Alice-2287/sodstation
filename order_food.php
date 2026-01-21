<?php
// PHP INCLUDES
// สมมติว่าไฟล์เหล่านี้มีอยู่จริง
// $pageTitle ถูกกำหนดในโค้ดส่วนล่าง แต่ย้าย include ขึ้นมาด้านบนสุด
include "connect.php";
include 'Includes/functions/functions.php';
include "Includes/templates/header.php";
// include "Includes/templates/navbar.php"; // *** ลบบรรทัดนี้ตามที่คุณระบุไว้ในโค้ดแรก ***

// Getting website settings (คงไว้ตามโค้ดเดิม)
$stmt_web_settings = $con->prepare("SELECT * FROM website_settings");
$stmt_web_settings->execute();
$web_settings = $stmt_web_settings->fetchAll();

// ---------------------------------------------------------------------
// 🚩 ส่วนจัดการการสั่งซื้อจาก JavaScript (PHP Order Processing Logic)
// ---------------------------------------------------------------------

if(isset($_POST['submit_order_food_form']) && $_SERVER['REQUEST_METHOD'] === 'POST')
{
    // 1. รับข้อมูลตะกร้าสินค้าที่แปลงเป็น JSON มาจาก JavaScript
    $selected_menus_json = $_POST['selected_menus_json'] ?? '[]';
    $selected_menus = json_decode($selected_menus_json, true);

    if (empty($selected_menus)) {
        echo "<div class='alert alert-danger'>ไม่พบรายการอาหารในคำสั่งซื้อ!</div>";
    } else {
        // Client Details (รับข้อมูลลูกค้าจากฟอร์ม)
        $client_full_name = test_input($_POST['client_full_name'] ?? '');
        $delivery_address = test_input($_POST['client_delivery_address'] ?? '');
        $client_phone_number = test_input($_POST['client_phone_number'] ?? '');
        $client_email = test_input($_POST['client_email'] ?? '');

        // เริ่ม Transaction
        $con->beginTransaction();
        try
        {
            // 1. หา ID ถัดไปของตาราง clients
            $stmtgetCurrentClientID = $con->prepare("SELECT AUTO_INCREMENT FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = 'restaurant_website' AND TABLE_NAME = 'clients'");
            $stmtgetCurrentClientID->execute();
            $client_id = $stmtgetCurrentClientID->fetchColumn(); // ใช้ fetchColumn แทน fetch()

            // 2. Insert ข้อมูลลูกค้า
            $stmtClient = $con->prepare("insert into clients(client_name,client_phone,client_email) 
                             values(?,?,?)");
            $stmtClient->execute(array($client_full_name,$client_phone_number,$client_email));
            $client_id_inserted = $con->lastInsertId(); // ใช้ ID ที่เพิ่งถูก Insert

            // 3. หา ID ถัดไปของตาราง placed_orders
            $stmtgetCurrentOrderID = $con->prepare("SELECT AUTO_INCREMENT FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = 'restaurant_website' AND TABLE_NAME = 'placed_orders'");
            $stmtgetCurrentOrderID->execute();
            $order_id = $stmtgetCurrentOrderID->fetchColumn(); // ใช้ fetchColumn แทน fetch()
            
            // 4. Insert ข้อมูลการสั่งซื้อหลัก
            $stmt_order = $con->prepare("insert into placed_orders(order_time, client_id, delivery_address) values(?, ?, ?)");
            $stmt_order->execute(array(Date("Y-m-d H:i:s"), $client_id_inserted, $delivery_address));
            $order_id_inserted = $con->lastInsertId(); // ใช้ ID ที่เพิ่งถูก Insert
            
            // 5. Insert รายการอาหารที่สั่งซื้อ (in_order table)
            // (เราสมมติว่า item name ใน JS เป็น menu_id ใน DB สำหรับโค้ดที่รวดเร็ว)
            // *** หมายเหตุ: ในระบบจริง ควรส่ง menu_id จริงจาก HTML ไปยัง JS และจาก JS มายัง PHP
            foreach($selected_menus as $menu_item)
            {
                // **ในตัวอย่างนี้ เราจะใช้ชื่อเมนูเป็นตัวอย่างแทน menu_id จริง ซึ่งคุณต้องแก้ไข
                // ถ้าใน DB มีการเก็บรายละเอียดอื่นๆ เช่น Quantity, Note, Price ในตาราง in_order
                // คุณจะต้องสร้างตาราง in_order ให้มีฟิลด์เหล่านั้นด้วย
                $menu_name_for_db = $menu_item['name']; // แทนด้วย menu_id จริง
                $item_qty = $menu_item['qty'];
                $item_note = $menu_item['note'];
                $item_price = $menu_item['price'];

                // *********** แก้ไข SQL ให้สอดคล้องกับตาราง in_order จริงของคุณ ***********
                // ตาราง in_order ที่มี Quantity และ Note
                $stmt = $con->prepare("INSERT INTO in_order(order_id, item_name, quantity, price, note) VALUES(?, ?, ?, ?, ?)");
                $stmt->execute(array($order_id_inserted, $menu_name_for_db, $item_qty, $item_price, $item_note));
                // *************************************************************************
            }
            
            $con->commit();
            echo "<script>alert('สั่งซื้อสำเร็จแล้ว! เราจะรีบดำเนินการให้เร็วที่สุด. รหัสสั่งซื้อ: {$order_id_inserted}'); window.location.href = 'menu.php';</script>";
            
        }
        catch(Exception $e)
        {
            $con->rollBack();
            echo "<script>alert('เกิดข้อผิดพลาดในการสั่งซื้อ: " . htmlspecialchars($e->getMessage()) . "');</script>";
        }
    }
}

// ---------------------------------------------------------------------
// ------------------- สิ้นสุดส่วน PHP Logic ---------------------------
// ---------------------------------------------------------------------
?>

<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>เมนูร้านอาหาร</title>
    <link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    
    <style>
        :root {
            /* --- สีชมพูพาสเทล --- */
            --primary-color: #f7a8b8; /* ชมพูอ่อนหลัก */
            --primary-darker: #e68e9e; /* ชมพูเข้มขึ้นเมื่อ Hover */
            --secondary-color: #333; /* สีตัวอักษรหลัก */
            --bg-light: #fff7fa; /* พื้นหลังอ่อนมาก */
            --bg-dark: #3c3038; /* สี Sidebar เข้ม */
            --text-light: #f0f0f0;
            --border-color: #ddd;
            --shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        * {
            box-sizing: border-box;
            font-family: 'Prompt', sans-serif;
        }

        body {
            margin: 0;
            padding: 0;
            background-color: var(--bg-light);
            color: var(--secondary-color);
        }

        /* TOP BAR (แถบชื่อร้าน "ร้านโสด station" และตะกร้า) */
        .topbar {
            width: 100%;
            height: 70px;
            background: white; 
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 25px;
            color: var(--secondary-color);
            font-size: 24px;
            font-weight: 700;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1); 
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1000;
        }
        
        .topbar div:nth-child(2) {
            display: flex;
            align-items: center;
            cursor: pointer;
            padding: 8px 15px;
            border-radius: 50px;
            background-color: var(--primary-color);
            color: var(--secondary-color); /* เปลี่ยนเป็นสีเข้มเพื่อให้ตัดกับชมพูพาสเทล */
            transition: background-color 0.2s;
            font-size: 18px;
            font-weight: 600;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .topbar div:nth-child(2):hover {
            background-color: var(--primary-darker);
        }

        /* container-menu */
        .container-menu {
            display: flex;
            overflow: hidden;
            margin-top: 70px; 
            height: calc(100vh - 70px);
        }

        /* SIDEBAR */
        .sidebar {
            width: 280px;
            background: var(--bg-dark); /* สีเข้มสำหรับ Sidebar */
            color: var(--text-light);
            padding: 20px;
            box-shadow: 2px 0 5px rgba(0,0,0,0.1);
            overflow-y: auto;
            flex-shrink: 0;
        }

        .sidebar h2 {
            margin-bottom: 25px;
            color: var(--primary-color);
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 10px;
            font-size: 20px;
            font-weight: 600;
        }

        .sidebar ul {
            list-style: none;
            padding: 0;
        }

        .sidebar ul li {
            padding: 15px;
            margin-bottom: 8px;
            background: #55484c; /* สีเข้มอ่อนกว่า bg-dark เล็กน้อย */
            border-radius: 8px;
            cursor: pointer;
            transition: 0.3s;
            font-weight: 400;
            display: flex;
            align-items: center;
        }

        .sidebar ul li:hover,
        .sidebar ul li.active {
            background: var(--primary-color);
            color: var(--secondary-color); /* เปลี่ยนเป็นสีเข้มเพื่อให้ตัดกับชมพูพาสเทล */
            transform: translateX(5px);
            font-weight: 600;
        }

        /* MENU CONTENT */
        .menu-content {
            flex: 1;
            padding: 25px;
            overflow-y: auto;
        }

        .menu-category {
            margin-bottom: 40px;
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: var(--shadow);
        }

        .menu-category h2 {
            margin-top: 0;
            margin-bottom: 20px;
            border-bottom: 3px solid var(--primary-color);
            padding-bottom: 10px;
            color: var(--secondary-color);
            font-size: 28px;
            font-weight: 700;
        }

        /* MENU ITEM */
        .menu-item {
            display: flex;
            flex-direction: column;
            padding: 15px 0;
            border-bottom: 1px solid #eee;
        }
        
        .menu-item:last-child {
            border-bottom: none;
        }

        .menu-left {
            font-size: 18px;
            font-weight: 600;
            color: var(--secondary-color);
            margin-bottom: 10px;
        }
        
        .menu-price {
            color: var(--primary-darker); /* ใช้สีเข้มขึ้นมาหน่อย */
            font-weight: 700;
            margin-left: 10px;
        }

        .menu-controls {
            display: flex;
            align-items: center;
            gap: 15px;
            justify-content: flex-end;
        }

        .menu-controls input[type="number"],
        .menu-controls input[type="text"] {
            padding: 8px 10px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            font-size: 14px;
            transition: border-color 0.2s;
        }
        
        .menu-controls input:focus {
            border-color: var(--primary-color);
            outline: none;
        }

        .menu-controls button {
            padding: 8px 20px;
            background: var(--primary-color);
            color: var(--secondary-color); /* เปลี่ยนเป็นสีเข้ม */
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            transition: background-color 0.2s, transform 0.1s;
        }
        
        .menu-controls button:hover {
            background-color: var(--primary-darker);
            transform: translateY(-1px);
        }
        
        /* Cart Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 1001;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            overflow: auto;
            background-color: rgba(0,0,0,0.4);
            padding-top: 60px;
        }
        
        .modal-content {
            background-color: #fefefe;
            margin: 5% auto;
            padding: 20px;
            border: 1px solid #888;
            width: 80%;
            max-width: 600px;
            border-radius: 10px;
            position: relative;
            box-shadow: var(--shadow);
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
        }
        
        .close:hover,
        .close:focus {
            color: #000;
            text-decoration: none;
            cursor: pointer;
        }
        
        #cartItemsList {
            list-style: none;
            padding: 0;
        }
        
        #cartItemsList li {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px dashed #eee;
            font-size: 16px;
        }
        
        .cart-item-info {
            flex: 1;
            margin-right: 10px;
        }
        
        .cart-item-name {
            font-weight: 600;
            color: var(--primary-darker); 
        }
        
        .cart-item-note {
            font-size: 12px;
            color: #666;
        }
        
        .cart-item-controls {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .cart-item-controls button {
            background: none;
            border: none;
            color: var(--primary-darker);
            cursor: pointer;
            padding: 5px;
        }
        
        .cart-item-controls input[type="number"] {
            width: 50px;
            text-align: center;
        }
        
        #cartTotal {
            font-size: 20px;
            font-weight: 700;
            margin-top: 15px;
            padding-top: 10px;
            border-top: 2px solid var(--primary-color);
        }

        /* ปุ่มสั่งซื้อใน Modal */
        .modal-content button {
            background-color: var(--primary-color) !important;
            color: var(--secondary-color) !important;
        }
        .modal-content button:hover {
            background-color: var(--primary-darker) !important;
        }
        
        /* responsive */
        @media (max-width: 900px) {
            .container-menu { flex-direction: column; height: auto; }
            .sidebar { width: 100%; max-height: 200px; }
            .menu-item { flex-direction: column; align-items: flex-start; }
            .menu-controls { justify-content: flex-start; margin-top: 10px; }
        }
        
        /* สไตล์เพิ่มเติมสำหรับฟอร์มลูกค้าใน Modal */
        .client_details_tab .form-control {
            background-color: #fff;
            border-radius: 6px; /* เปลี่ยนจาก 0 ให้เข้ากับดีไซน์ */
            padding: 10px; /* ลด padding เพื่อให้ Modal ไม่ใหญ่เกินไป */
            box-shadow: none;
            border: 1px solid #ddd;
            width: 100%;
            margin-bottom: 10px;
            font-size: 16px;
        }
        .client_details_tab .form-control:focus {
            border-color: var(--primary-color);
        }
    </style>
</head>
<body>

<div class="topbar">
    <div>ร้านโสด station</div>
    <div style="cursor:pointer;" onclick="openCart()">
        <i class="fas fa-shopping-cart" style="margin-right: 8px;"></i>
        ตะกร้าสินค้า (<span id="cartCount">0</span>)
    </div>
</div>

<div class="container-menu">

    <div class="sidebar">
        <h2><i class="fas fa-list-alt" style="margin-right: 8px;"></i> หมวดหมู่อาหาร</h2>
        <ul>
            <li class="active" onclick="filterMenu('all', this)"><i class="fas fa-utensils" style="margin-right: 8px;"></i> ทั้งหมด</li>
            <li onclick="filterMenu('เมนูแนะนำ', this)"><i class="fas fa-star" style="margin-right: 8px;"></i> เมนูแนะนำ</li>
            <li onclick="filterMenu('ทานเล่น', this)"><i class="fas fa-cookie" style="margin-right: 8px;"></i> ทานเล่น</li>
            <li onclick="filterMenu('ทอด-ย่าง', this)"><i class="fas fa-fire-alt" style="margin-right: 8px;"></i> ทอด-ย่าง</li>
            <li onclick="filterMenu('ผัด', this)"><i class="fas fa-pepper-hot" style="margin-right: 8px;"></i> ผัด</li>
            <li onclick="filterMenu('ยำ-ส้มตำ', this)"><i class="fas fa-lemon" style="margin-right: 8px;"></i> ยำ-ส้มตำ</li>
            <li onclick="filterMenu('ต้ม', this)"><i class="fas fa-soup" style="margin-right: 8px;"></i> ต้ม</li>
            <li onclick="filterMenu('อาหารจานเดียว', this)"><i class="fas fa-bowl-rice" style="margin-right: 8px;"></i> อาหารจานเดียว</li>
        </ul>
    </div>

    <div class="menu-content" id="menuContainer">

        <?php
        // ข้อมูลเมนูที่ถูก hardcode ไว้ (สามารถแทนที่ด้วยการดึงจาก DB จริง)
        $categories = [
            "เมนูแนะนำ" => [
                ["name" => "หัวกุ้งทอด", "price" => 79],
                ["name" => "เอ็นไก่ทอด", "price" => 99],
                ["name" => "ปีกไก่ทอด", "price" => 109],
                // ... รายการอื่นๆ ...
            ],
            "ทานเล่น" => [
                ["name" => "ถั่วแระญี่ปุ่น", "price" => 59],
                // ... รายการอื่นๆ ...
            ],
            // ... หมวดหมู่อื่นๆ ...
            "ทอด-ย่าง" => [
                 ["name" => "เอ็นไก่ทอด", "price" => 99],
                 ["name" => "ปีกไก่ทอด/ราดน้ำปลา", "price" => "99-199"],
                 ["name" => "ไส้อ่อนทอดกระเทียม", "price" => 199],
                 ["name" => "ฮังเล กรอบ", "price" => 99],
                 ["name" => "แหนมกระดูกอ่อน", "price" => 99],
                 ["name" => "สามชั้นทอดน้ำปลา", "price" => 129],
                 ["name" => "หมูย่าง จิ้มแจ่ว", "price" => 99],
                 ["name" => "คอหมูย่าง จิ้มแจ่ว", "price" => 199],
                 ["name" => "หมูแดดเดียว", "price" => 99],
                 ["name" => "เนื้อแดดเดียว", "price" => 129],
                 ["name" => "ไก่/ปลาครีมมะนาว", "price" => 109],
                 ["name" => "ปลาทอดซอสมะนาว", "price" => 159],
                 ["name" => "กุ้งทอดซอสมะขาม", "price" => 149],
                 ["name" => "ปลาหมึกทอดราดน้ำปลา", "price" => 149],
                 ["name" => "กุ้งชุบแป้งทอด", "price" => 139],
                 ["name" => "ปลากระพงปลาทับทิมทอดสมุนไพร/ราดน้ำปลา/ยำสมุนไพร ผัด", "price" => 279]
            ],
            "ผัด" => [
                ["name" => "สามชั้นคั่วพริกเกลือ", "price" => 139],
                ["name" => "เต้าหู้ไข่ คั่วพริกเกลือ", "price" => 99],
                ["name" => "กุ้ง /ปลาหมึกคั่วพริกเกลือ", "price" => 169],
                ["name" => "ผัดขี้เมา หมู/เนื้อ/ทะเล", "price" => "139-199"],
                ["name" => "เย็นตาโฟผัดแห้ง", "price" => 189],
                ["name" => "ผัดมาม่าแซ่บแห้งทะเล", "price" => 189],
                ["name" => "กระหล่ำปลีทอดน้ำปลา", "price" => 99],
                ["name" => "ไก่ผัดเม็ดมะม่วงหิมพานต์", "price" => 159],
                ["name" => "ปลาผัดคืนช่าย", "price" => 139]
            ],
            "ยำ-ส้มตำ" => [
                ["name" => "ยำวุ้นเส้นโบราณ", "price" => 89],
                ["name" => "ส้มตำไทย/ ตำลาว/ตำปู-ปลาร้า", "price" => 79],
                ["name" => "ส้มตำไทย/ปูปลาร้า + หมูยอ", "price" => 89],
                ["name" => "ส้มตำ+กุ้ง/หมึก/ทะเล", "price" => "129-149"],
                ["name" => "ยำแหนมสด", "price" => 99],
                ["name" => "ยำถั่วพู กุ้ง", "price" => 159],
                ["name" => "ยำคะน้า/ตะไคร้ กุ้ง", "price" => 139],
                ["name" => "ยำวุ้นเส้น หมูสับ", "price" => 79],
                ["name" => "ยำหมูยอ", "price" => 89],
                ["name" => "ยำสามกรอบ", "price" => 159],
                ["name" => "ยำรวมทะเล", "price" => 149],
                ["name" => "ยำหมูมะนาว/วาซาบิ", "price" => "99-109"],
                ["name" => "ยำเอ็นไก่ทอด", "price" => 109],
                ["name" => "เนื้อลวก", "price" => 129],
                ["name" => "พล่าหมูย่าง/กุ้ง/ปลาหมึก", "price" => "119-139"],
                ["name" => "ยำผักบุ้งกรอบ(กุ้งหมูสับ)", "price" => 149],
                ["name" => "กุ้งแช่น้ำปลา", "price" => 99],
                ["name" => "แซลมอน/กุ้ง ดองซีอิ๊ว", "price" => "139-199"],
                ["name" => "เหลาปลาร้ากุ้งสด/ทะเล", "price" => "139-149"],
                ["name" => "เหลาปลาร้าหมูยอ", "price" => 89],
                ["name" => "ยำไข่เยี่ยวม้า", "price" => 99],
                ["name" => "ยำมาม่าหมูสับ/หมูยอ/กุ้ง/ทะเล", "price" => "89-139"],
                ["name" => "กุ้ง/ทะเล ลวกจิ้ม", "price" => "129-159"],
                ["name" => "หมูยอหนัง จิ้มซีฟู๊ด", "price" => 89]
            ],
            "ต้ม" => [
                ["name" => "ต้มยำกุ้ง / ทะเลหม้อไฟ", "price" => "189-199"],
                ["name" => "มาม่าต้มยำทะเลหม้อไฟ", "price" => 199],
                ["name" => "ต้มแซ่บเอ็นแก้วหม้อไฟ", "price" => 169],
                ["name" => "ต้มแซ่บกระดูกอ่อนหม้อไฟ", "price" => 149],
                ["name" => "ต้มแซ่บหมูยอหม้อไฟ", "price" => 129],
                ["name" => "ต้มโคล้งปลาย่าง", "price" => 149],
                ["name" => "เนื้อตุ๋น/แซ่บหม้อไฟ", "price" => 199],
                ["name" => "ต้มจืดเต้าหู้ หมูสับ", "price" => 99],
                ["name" => "ไข่ตุ๋นทะเลหม้อไฟ(รอนาน)", "price" => 199],
                ["name" => "กุ้งอบวุ้นเส้น", "price" => 139],
                ["name" => "กุ้งนึ่งมะนาว", "price" => 129]
            ],
            "อาหารจานเดียว" => [
                ["name" => "ข้าวผัดหมู/เนื้อ", "price" => "69-199"],
                ["name" => "ข้าวผัดกุ้ง/ปลาหมึก", "price" => "79-199"],
                ["name" => "ข้าวผัดทะเล", "price" => "89-199"],
                ["name" => "ผัดซีอิ๊ว/เนื้อ/กุ้ง/ทะเล", "price" => "69-89"],
                ["name" => "ข้าวกระเพราหมู/เนื้อ/ทะเล", "price" => "69-89"],
                ["name" => "ข้าวกระเพราไข่เยี่ยวม้า", "price" => 89],
                ["name" => "ผัดมาม่าหมู/ทะเล", "price" => "68-99"],
                ["name" => "มาม่าผัดขี้เมาหมู/เนื้อ/กุ้ง/ทะเล", "price" => "79-99"],
                ["name" => "ข้าวคะน้าหมู/เนื้อน้ำมันหอย", "price" => "69-89"],
                ["name" => "ข้าวคะน้าเนื้อน้ำมันหอย", "price" => 79],
                ["name" => "ข้าวหมู/กุ้ง กระเทียม", "price" => "79/99"],
                ["name" => "ข้าวไข่เจียวหมูสับ/กุ้ง", "price" => "69/79"],
                ["name" => "ไข่ดาว", "price" => 15],
                ["name" => "ข้าว", "price" => 15]
            ]
        ];

        foreach($categories as $cat => $items){
            echo "<div class='menu-category' data-category='{$cat}'>";
            echo "<h2>{$cat}</h2>";
            foreach($items as $item){
                $m = $item['name'];
                $price = $item['price'];
                $safe_id = 'item_' . substr(md5($m . $price), 0, 8);
                $escaped_name = htmlspecialchars($m, ENT_QUOTES);
                
                $display_price = is_numeric($price) ? number_format($price) . ".-" : $price . ".-";
                
                // ใช้ราคาเริ่มต้นสำหรับคำนวณ หากเป็นช่วงราคา ให้ใช้เลขแรก
                $calc_price = is_numeric($price) ? $price : explode('-', $price)[0];
                $calc_price = str_replace(',', '', $calc_price); // ลบ comma ที่อาจมีในราคา

                // ใช้ json_encode เพื่อให้ค่า string/float ถูกส่งไปยัง JS ได้อย่างปลอดภัย
                $js_name = json_encode($m);
                $js_calc_price = json_encode((float)$calc_price);
                $js_safe_id = json_encode($safe_id);
                
                echo "
                <div class='menu-item' data-price='{$calc_price}'>
                    <div class='menu-left'>
                        {$escaped_name} 
                        <span class='menu-price'>{$display_price}</span>
                    </div>
                    <div class='menu-controls'>
                        <input type='number' id='qty-{$safe_id}' value='1' min='1' style='width:60px;'>
                        <input type='text' id='note-{$safe_id}' placeholder='หมายเหตุ: เผ็ดน้อย, ไม่ใส่ผัก' style='width:180px;'>
                        <button onclick='addToCart({$js_name}, {$js_calc_price}, {$js_safe_id})'>
                            <i class='fas fa-plus'></i> เพิ่ม
                        </button>
                    </div>
                </div>
                ";
            }
            echo "</div>";
        }
        ?>

    </div>
</div>

<div id="cartModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeCart()">&times;</span>
        <h2><i class="fas fa-shopping-cart" style="margin-right: 8px;"></i> ตะกร้าสินค้า</h2>
        
        <div id="cartTab" class="order_food_tab" style="display:block;">
            <ul id="cartItemsList">
            </ul>
            <p id="cartTotal">รวม: 0.00 บาท</p>
            <button style="width: 100%; padding: 10px; border: none; border-radius: 6px; font-size: 18px; margin-top: 15px;" onclick="nextPrev(1)">
                <i class="fas fa-arrow-right" style="margin-right: 8px;"></i> ดำเนินการต่อ
            </button>
        </div>
        
        <div id="clientTab" class="order_food_tab">
            <form id="orderFoodForm" method="POST" action="">
                <h3 style="border-bottom: 1px solid #eee; padding-bottom: 10px; margin-top: 0;"><i class="fas fa-user-circle"></i> ข้อมูลลูกค้าและจัดส่ง</h3>
                <div class="client_details_tab">
                    <input type="text" name="client_full_name" class="form-control" placeholder="ชื่อ-นามสกุล" required>
                    <input type="text" name="client_delivery_address" class="form-control" placeholder="ที่อยู่จัดส่ง" required>
                    <input type="text" name="client_phone_number" class="form-control" placeholder="เบอร์โทรศัพท์" required>
                    <input type="email" name="client_email" class="form-control" placeholder="อีเมล (ไม่บังคับ)">
                </div>
                
                <input type="hidden" name="selected_menus_json" id="selectedMenusJsonInput">
                <input type="hidden" name="submit_order_food_form" value="1">

                <div style="overflow:auto; margin-top: 15px;">
                    <button type="button" onclick="nextPrev(-1)" style="float: left; background: #6c757d !important; color: white !important;">
                        <i class="fas fa-arrow-left"></i> ย้อนกลับ
                    </button>
                    <button type="button" onclick="checkout()" style="float: right; padding: 10px 20px;">
                        <i class="fas fa-cash-register" style="margin-right: 8px;"></i> ยืนยันคำสั่งซื้อ
                    </button>
                </div>
            </form>
        </div>
        
        <div style="text-align:center; margin-top:10px;">
            <span class="step active"></span>
            <span class="step"></span>
        </div>
        
    </div>
</div>

<script>
    let cart = []; 
    let currentTab = 0; // 0 = Cart, 1 = Client Details

    function filterMenu(category, element) {
        let menus = document.querySelectorAll('.menu-category');
        menus.forEach(menu => {
            menu.style.display = (category === 'all' || menu.dataset.category === category) ? 'block' : 'none';
        });
        
        document.querySelectorAll('.sidebar ul li').forEach(li => {
            li.classList.remove('active');
        });
        element.classList.add('active');
    }

    function addToCart(itemName, itemPrice, safeId) {
        let qtyEl = document.getElementById("qty-" + safeId);
        let noteEl = document.getElementById("note-" + safeId);
        
        let qty = parseInt(qtyEl.value);
        let note = noteEl.value.trim();
        
        if (qty < 1 || isNaN(qty)) {
            alert('โปรดระบุจำนวนอย่างน้อย 1');
            return;
        }

        // ใช้ safeId ร่วมกับ note เพื่อให้สามารถสั่งเมนูเดียวกันแต่หมายเหตุต่างกันได้
        const cartItemId = safeId + '_' + Date.now(); 

        let item = {
            id: cartItemId,
            name: itemName,
            price: itemPrice,
            qty: qty,
            note: note,
            total: itemPrice * qty
        };

        cart.push(item);
        
        // รีเซ็ตค่าในช่องกรอก
        qtyEl.value = 1;
        noteEl.value = '';

        updateCartCount();
        alert(`เพิ่มเมนู "${itemName}" จำนวน ${qty} รายการ ลงในตะกร้าแล้ว`);
    }

    function updateCartCount() {
        document.getElementById('cartCount').textContent = cart.length;
    }

    function updateCartDisplay() {
        const list = document.getElementById('cartItemsList');
        const totalEl = document.getElementById('cartTotal');
        let grandTotal = 0;
        
        list.innerHTML = ''; 

        cart.forEach(item => {
            item.total = item.price * item.qty;
            grandTotal += item.total;
            
            const listItem = document.createElement('li');
            listItem.innerHTML = `
                <div class="cart-item-info">
                    <div class="cart-item-name">${item.name} <span style="font-size: 14px; font-weight: 400;">(${item.price.toFixed(2)}.-)</span></div>
                    ${item.note ? `<div class="cart-item-note"><i class="fas fa-info-circle"></i> ${item.note}</div>` : ''}
                </div>
                <div class="cart-item-controls">
                    <input type="number" value="${item.qty}" min="1" onchange="updateCartItemQty('${item.id}', this.value)">
                    <span style="width: 70px; text-align: right; font-weight: 600;">${item.total.toFixed(2)}.-</span>
                    <button onclick="removeFromCart('${item.id}')"><i class="fas fa-trash-alt"></i></button>
                </div>
            `;
            list.appendChild(listItem);
        });

        if (cart.length === 0) {
            list.innerHTML = '<li>ยังไม่มีสินค้าในตะกร้า</li>';
        }

        totalEl.textContent = `รวม: ${grandTotal.toFixed(2)} บาท`;
        updateCartCount();
        showTab(currentTab);
    }

    function updateCartItemQty(itemId, newQty) {
        let qty = parseInt(newQty);
        let itemIndex = cart.findIndex(item => item.id === itemId);
        
        if (itemIndex > -1) {
            if (qty < 1 || isNaN(qty)) {
                removeFromCart(itemId);
            } else {
                cart[itemIndex].qty = qty;
                updateCartDisplay();
            }
        }
    }

    function removeFromCart(itemId) {
        cart = cart.filter(item => item.id !== itemId);
        updateCartDisplay();
    }

    function openCart() {
        if (currentTab !== 0) {
            currentTab = 0; // รีเซ็ตไปที่ Tab ตะกร้าเมื่อเปิด
        }
        document.getElementById('cartModal').style.display = 'block';
        updateCartDisplay();
    }
    
    function closeCart() {
        document.getElementById('cartModal').style.display = 'none';
    }

    // ฟังก์ชันจัดการ Multi-step Tab
    function showTab(n) {
        const tabs = document.getElementsByClassName("order_food_tab");
        const steps = document.getElementsByClassName("step");
        
        for (let i = 0; i < tabs.length; i++) {
            tabs[i].style.display = "none";
            steps[i].classList.remove("active", "finish");
        }
        
        if (n < tabs.length) {
            tabs[n].style.display = "block";
            steps[n].classList.add("active");
        }
    }
    
    function nextPrev(n) {
        if (n === 1 && currentTab === 0) {
             if (cart.length === 0) {
                alert('โปรดเพิ่มรายการอาหารในตะกร้าก่อนดำเนินการต่อ');
                return false;
            }
        }
        
        currentTab = currentTab + n;

        if (currentTab >= document.getElementsByClassName("order_food_tab").length) {
            // ถึงขั้นตอนสุดท้ายแล้ว: ให้เรียก checkout()
            currentTab = document.getElementsByClassName("order_food_tab").length - 1; // ป้องกันไม่ให้เกินขอบเขต
            checkout();
            return false;
        }

        showTab(currentTab);
    }

    function checkout() {
        const form = document.getElementById('orderFoodForm');
        
        // ตรวจสอบความถูกต้องของข้อมูล (Validation) ใน Tab ลูกค้า
        if (currentTab === 1 && !form.checkValidity()) {
            form.reportValidity(); // แสดงข้อความ error ของ HTML5 validation
            return;
        }

        // 1. ตรวจสอบตะกร้า
        if (cart.length === 0) {
            alert('ตะกร้าสินค้าว่างเปล่า!');
            return;
        }

        // 2. แปลง Array ตะกร้าสินค้าให้เป็น JSON
        const cartJson = JSON.stringify(cart);

        // 3. ใส่ JSON เข้าไปใน Hidden Input เพื่อส่งไปยัง PHP
        document.getElementById('selectedMenusJsonInput').value = cartJson;

        // 4. ส่ง Form
        form.submit();
        
        // หลังจาก submit แล้ว PHP จะเป็นผู้จัดการต่อ
    }

    window.onclick = function(event) {
        const modal = document.getElementById('cartModal');
        if (event.target == modal) {
            closeCart();
        }
    }
    
    document.addEventListener('DOMContentLoaded', () => {
        updateCartCount();
        showTab(currentTab);
    });
</script>

<?php include "Includes/templates/footer.php"; ?>
</body>
</html>