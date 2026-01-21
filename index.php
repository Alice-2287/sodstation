<?php

// PHP INCLUDES

include "connect.php";

include 'Includes/functions/functions.php';



// -----------------------------------------------------------------------------

// ส่วนที่ 1: ดักจับการสั่งอาหาร (Backend Logic)

// -----------------------------------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    header('Content-Type: application/json'); // บอก Browser ว่าตอบกลับเป็น JSON

    

    // รับข้อมูล

    $input = json_decode(file_get_contents('php://input'), true);



    if (isset($input['cart']) && !empty($input['cart']) && isset($input['table'])) {

        try {

            $table = $input['table'];

            $cart = $input['cart'];

            $clientId = 9; // ID ลูกค้าทั่วไป



            $con->beginTransaction();



            // 1. บันทึกหัวบิล

            $stmt = $con->prepare("INSERT INTO placed_orders (order_time, client_id, delivery_address, delivered, canceled) VALUES (NOW(), ?, ?, 0, 0)");

            $stmt->execute([$clientId, "Table: " . $table]);

            $orderId = $con->lastInsertId();



            // 2. บันทึกรายการ

            $stmtItem = $con->prepare("INSERT INTO in_order (order_id, menu_id, quantity, price, option_name, note) VALUES (?, ?, ?, ?, ?, ?)");

            

            foreach ($cart as $item) {

                $stmtItem->execute([

                    $orderId,

                    $item['menuId'],

                    $item['qty'],

                    $item['price'],

                    $item['type'],

                    $item['note']

                ]);

            }



            $con->commit();

            echo json_encode(['status' => 'success', 'orderId' => $orderId]);

            

        } catch (Exception $e) {

            $con->rollBack();

            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);

        }

    } else {

        echo json_encode(['status' => 'error', 'message' => 'ข้อมูลไม่ถูกต้อง']);

    }

    

    exit; 

}



// -----------------------------------------------------------------------------

// ส่วนที่ 2: เริ่มแสดงผลหน้าเว็บ (HTML)

// -----------------------------------------------------------------------------

include "Includes/templates/header.php";



$stmt_web_settings = $con->prepare("SELECT * FROM website_settings");

$stmt_web_settings->execute();

$web_settings = $stmt_web_settings->fetchAll();

?>

<!DOCTYPE html>

<html lang="th">

<head>

<meta charset="utf-8">

<meta name="viewport" content="width=device-width,initial-scale=1">

<title>ร้านโสด Station - เมนูอาหาร</title>

<link href="https://fonts.googleapis.com/css2?family=Prompt:wght@300;400;600;700&display=swap" rel="stylesheet">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

<style>

    :root {

        --primary-color: #ff4081;

        --primary-hover: #e91e63;

        --text-dark: #333;

        --text-grey: #666;

        --bg-light: #f8f9fa;

        --sidebar-bg: #212529;

        --border-color: #e0e0e0;

        --shadow: 0 2px 10px rgba(0,0,0,0.05);

        --topbar-height: 60px;

    }

    

    * { box-sizing: border-box; font-family: 'Prompt', sans-serif; }

    body { margin: 0; padding: 0; background-color: var(--bg-light); color: var(--text-dark); }



    /* --- TOPBAR --- */

    .topbar {

        width: 100%; height: var(--topbar-height); background: white;

        display: flex; justify-content: space-between; align-items: center;

        padding: 0 20px;

        box-shadow: 0 2px 5px rgba(0,0,0,0.05);

        position: fixed; top: 0; left: 0; z-index: 1000;

    }

    .brand-name { font-size: 20px; font-weight: 700; color: var(--text-dark); }

    .cart-btn-top {

        background-color: var(--primary-color); color: white;

        padding: 6px 15px; border-radius: 50px;

        cursor: pointer; font-weight: 600; font-size: 14px;

        transition: 0.2s; display: flex; align-items: center; gap: 8px;

    }

    .cart-btn-top:hover { background-color: var(--primary-hover); transform: translateY(-2px); }



    /* --- LAYOUT --- */

    .container-menu {

        display: flex; margin-top: var(--topbar-height); 

        height: calc(100vh - var(--topbar-height));

    }



    /* --- SIDEBAR (DESKTOP) --- */

    .sidebar {

        width: 260px; background: var(--sidebar-bg); color: #fff;

        padding: 20px; overflow-y: auto; flex-shrink: 0;

    }

    .sidebar-header {

        font-size: 18px; color: var(--primary-color); font-weight: 700;

        margin-bottom: 20px; padding-bottom: 10px; border-bottom: 1px solid #444;

    }

    .sidebar ul { list-style: none; padding: 0; margin: 0; }

    .sidebar li {

        padding: 12px 15px; margin-bottom: 5px; border-radius: 6px;

        cursor: pointer; transition: 0.2s; color: #ccc; font-weight: 300;

        display: flex; align-items: center; gap: 10px;

    }

    .sidebar li:hover, .sidebar li.active {

        background: var(--primary-color); color: white; font-weight: 500;

    }



    /* --- CONTENT AREA --- */

    .menu-content { flex: 1; padding: 30px; overflow-y: auto; }



    .category-section {

        background: white; border-radius: 12px; padding: 25px;

        margin-bottom: 30px; box-shadow: var(--shadow);

        border-top: 4px solid var(--primary-color);

    }

    .cat-title {

        font-size: 24px; font-weight: 700; margin-top: 0; margin-bottom: 20px;

        color: var(--text-dark);

    }



    /* --- MENU ITEM ROW --- */

    .menu-item {

        display: flex; justify-content: space-between; align-items: center;

        padding: 15px 0; border-bottom: 1px solid var(--border-color);

    }

    .menu-item:last-child { border-bottom: none; }



    .menu-info { flex: 1; }

    .menu-name { font-size: 18px; font-weight: 600; color: var(--text-dark); }

    .menu-price { 

        color: var(--primary-color); font-weight: 700; font-size: 18px; margin-left: 10px; 

    }

    .menu-price-label { font-size: 14px; color: #888; font-weight: 400; }



    .menu-actions { display: flex; align-items: center; gap: 10px; }

    

    .input-qty {

        width: 60px; padding: 8px; text-align: center;

        border: 1px solid #ddd; border-radius: 4px; outline: none;

    }

    .input-note {

        width: 200px; padding: 8px;

        border: 1px solid #ddd; border-radius: 4px; outline: none; font-size: 14px;

    }

    .btn-add {

        background-color: var(--primary-color); color: white;

        border: none; padding: 8px 25px; border-radius: 4px;

        cursor: pointer; font-weight: 600; font-size: 16px;

        transition: 0.2s; white-space: nowrap;

    }

    .btn-add:hover { background-color: var(--primary-hover); }



    /* --- MODAL --- */

    .modal {

        display: none; position: fixed; z-index: 2000; left: 0; top: 0;

        width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);

    }

    .modal-content {

        background-color: white; margin: 10% auto; padding: 25px;

        border-radius: 10px; width: 90%; max-width: 500px;

        position: relative; box-shadow: 0 5px 15px rgba(0,0,0,0.2);

        animation: fadeIn 0.3s;

    }

    @keyframes fadeIn { from {opacity: 0; transform: translateY(-20px);} to {opacity: 1; transform: translateY(0);} }

    .close-modal { position: absolute; right: 20px; top: 15px; font-size: 28px; cursor: pointer; color: #aaa; }

    .modal-title { margin-top: 0; color: var(--primary-color); border-bottom: 2px solid #eee; padding-bottom: 10px; }



    .price-option {

        display: block; padding: 15px; margin: 10px 0;

        border: 2px solid #eee; border-radius: 8px; cursor: pointer;

        transition: 0.2s; position: relative;

    }

    .price-option.selected { border-color: var(--primary-color); background: #fff0f3; }

    .price-val { float: right; font-weight: bold; color: var(--primary-color); }

    .btn-confirm {

        width: 100%; padding: 12px; background: var(--primary-color);

        color: white; border: none; border-radius: 6px; font-size: 18px; margin-top: 15px; cursor: pointer;

    }



    .cart-item { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px dashed #eee; }

    .cart-total { font-size: 20px; font-weight: bold; text-align: right; margin-top: 20px; color: var(--primary-color); }



    /* --- RESPONSIVE MOBILE --- */

    @media (max-width: 768px) {

        .container-menu { flex-direction: column; height: auto; }

        

        /* เปลี่ยน Sidebar เป็น Horizontal Scroll */

        .sidebar { 

            width: 100%; height: auto; 

            padding: 10px; background: #fff;

            position: sticky; top: var(--topbar-height); z-index: 900;

            border-bottom: 1px solid #ddd;

            box-shadow: 0 2px 5px rgba(0,0,0,0.05);

            display: flex; overflow-x: auto; white-space: nowrap;

        }

        .sidebar-header { display: none; } /* ซ่อนหัวข้อบนมือถือ */

        .sidebar ul { display: flex; gap: 10px; }

        .sidebar li {

            margin: 0; padding: 8px 15px;

            background: #f1f1f1; color: #555;

            border-radius: 20px; /* ทรงแคปซูล */

            font-size: 14px; flex-shrink: 0; border: 1px solid #eee;

        }

        .sidebar li.active {

            background: var(--primary-color); color: white; border-color: var(--primary-color);

        }



        /* ปรับ Layout รายการอาหาร */

        .menu-content { padding: 15px; overflow: visible; }

        .category-section { padding: 15px; }

        .cat-title { font-size: 20px; }



        .menu-item { flex-direction: column; align-items: flex-start; padding-bottom: 20px; }

        .menu-info { 

            width: 100%; display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; 

        }

        .menu-name { font-size: 16px; }

        .menu-price { margin-left: 0; }



        .menu-actions { width: 100%; justify-content: space-between; gap: 5px; }

        .input-qty { width: 50px; }

        .input-note { flex: 1; width: auto; } /* ขยายเต็มพื้นที่ */

        .btn-add { padding: 8px 15px; }



        /* Modal บนมือถือ */

        .modal-content { width: 95%; margin: 20% auto; padding: 20px; }

    }

</style>

</head>

<body>



<div class="topbar">

    <div class="brand-name">โสด Station</div>

    <div class="cart-btn-top" onclick="openCart()">

        <i class="fas fa-shopping-cart"></i> <span id="cartCount">0</span>

    </div>

</div>



<div class="container-menu">



    <div class="sidebar">

        <div class="sidebar-header"><i class="fas fa-list"></i> หมวดหมู่อาหาร</div>

        <ul>

            <li class="active" onclick="filterMenu('all', this)"><i class="fas fa-utensils"></i> ทั้งหมด</li>

            <?php

            $stmt_cat = $con->prepare("SELECT * FROM categories ORDER BY category_id ASC");

            $stmt_cat->execute();

            $categories = $stmt_cat->fetchAll();

            foreach($categories as $cat) {

                echo "<li onclick=\"filterMenu('cat_{$cat['category_id']}', this)\"><i class='fas fa-tag'></i> {$cat['category_name']}</li>";

            }

            ?>

        </ul>

    </div>



    <div class="menu-content">

        <?php

        foreach($categories as $cat) {

            $cat_id = $cat['category_id'];

            

            // *** แก้ไขตรงนี้: เพิ่ม AND is_visible = 1 เพื่อกรองเมนูที่ซ่อนออก ***

            $stmt_menu = $con->prepare("SELECT * FROM menus WHERE category_id = ? AND is_visible = 1 ORDER BY menu_id ASC");

            $stmt_menu->execute(array($cat_id));

            $menus = $stmt_menu->fetchAll();



            if(count($menus) > 0) {

                echo "<div class='category-section' id='cat_{$cat_id}'>";

                echo "<h2 class='cat-title'>{$cat['category_name']}</h2>";



                foreach($menus as $menu) {

                    $normal_price = isset($menu['normal_price']) && $menu['normal_price'] > 0 ? $menu['normal_price'] : $menu['menu_price'];

                    $special_price = isset($menu['special_price']) ? $menu['special_price'] : 0;

                    $show_price = number_format($normal_price, 2);

                    $item_id = $menu['menu_id'];

                    

                    echo "

                    <div class='menu-item'>

                        <div class='menu-info'>

                            <span class='menu-name'>{$menu['menu_name']}</span>

                            <div>

                                <span class='menu-price'>{$show_price}.-</span>";

                    

                    if($special_price > 0) {

                        echo " <br><small class='menu-price-label'>(มีราคาพิเศษ)</small>";

                    }



                    echo "  </div>

                        </div>

                        <div class='menu-actions'>

                            <input type='number' id='qty_{$item_id}' class='input-qty' value='1' min='1'>

                            <input type='text' id='note_{$item_id}' class='input-note' placeholder='หมายเหตุ...'>

                            <button class='btn-add' 

                                onclick='checkPriceOption(

                                    {$item_id}, 

                                    \"".htmlspecialchars($menu['menu_name'])."\", 

                                    {$normal_price}, 

                                    {$special_price}

                                )'>

                                <i class='fas fa-plus'></i> เพิ่ม

                            </button>

                        </div>

                    </div>";

                }

                echo "</div>"; 

            }

        }

        ?>

    </div>

</div>



<div id="priceModal" class="modal">

    <div class="modal-content">

        <span class="close-modal" onclick="closePriceModal()">&times;</span>

        <h3 class="modal-title" id="modalMenuName">เลือกราคา</h3>

        

        <input type="hidden" id="modal_menu_id">

        <input type="hidden" id="modal_menu_name">

        <input type="hidden" id="modal_qty">

        <input type="hidden" id="modal_note">



        <div id="priceOptionsContainer"></div>



        <button class="btn-confirm" onclick="confirmAddToCart()">ยืนยันการเลือก</button>

    </div>

</div>



<div id="cartModal" class="modal">

    <div class="modal-content" style="max-width: 600px;">

        <span class="close-modal" onclick="closeCart()">&times;</span>

        <h3 class="modal-title"><i class="fas fa-shopping-cart"></i> ตะกร้าสินค้า</h3>

        

        <div style="margin-bottom: 20px;">

            <label>หมายเลขโต๊ะ: </label>

            <input type="number" id="tableNumber" class="input-note" placeholder="ระบุโต๊ะ..." style="width: 100px;" min="1" inputmode="numeric">

        </div>



        <div id="cartList" style="max-height: 300px; overflow-y: auto;"></div>



        <div class="cart-total" id="cartTotalDisplay">รวม: 0.00 บาท</div>

        <button class="btn-confirm" onclick="checkoutOrder()">สั่งอาหาร</button>

    </div>

</div>



<script>

    // 1. UI FUNCTIONS

    function filterMenu(catId, el) {

        document.querySelectorAll('.sidebar li').forEach(li => li.classList.remove('active'));

        el.classList.add('active');

        const sections = document.querySelectorAll('.category-section');

        

        // เลื่อนหน้าจอไปที่ส่วนนั้นๆ (สำหรับมือถือ)

        if(window.innerWidth <= 768 && catId !== 'all') {

            const element = document.getElementById(catId);

            if(element) {

                // คำนวณ offset เนื่องจากมี topbar และ sticky sidebar

                const headerOffset = 120; 

                const elementPosition = element.getBoundingClientRect().top;

                const offsetPosition = elementPosition + window.pageYOffset - headerOffset;

                window.scrollTo({ top: offsetPosition, behavior: "smooth" });

            }

        }



        sections.forEach(sec => {

            if (catId === 'all' || sec.id === catId) {

                sec.style.display = 'block';

            } else {

                // บน Desktop ซ่อนส่วนอื่น แต่บนมือถืออาจจะอยากโชว์หมดแล้วเลื่อนเอา (แล้วแต่ชอบ)

                // ในที่นี้ขอคง logic เดิมคือ ซ่อนอันที่ไม่เลือก

                sec.style.display = 'none'; 

            }

        });

    }



    // 2. CART LOGIC

    let cart = [];



    function checkPriceOption(id, name, normalPrice, specialPrice) {

        const qty = document.getElementById(`qty_${id}`).value;

        const note = document.getElementById(`note_${id}`).value;

        if(qty < 1) { alert('จำนวนต้องมากกว่า 0'); return; }



        if (specialPrice > 0) {

            openPriceModal(id, name, qty, note, normalPrice, specialPrice);

        } else {

            addToCart(id, name, normalPrice, qty, note, 'ธรรมดา');

        }

    }



    function openPriceModal(id, name, qty, note, normalPrice, specialPrice) {

        document.getElementById('modalMenuName').innerText = name;

        document.getElementById('modal_menu_id').value = id;

        document.getElementById('modal_menu_name').value = name;

        document.getElementById('modal_qty').value = qty;

        document.getElementById('modal_note').value = note;



        const container = document.getElementById('priceOptionsContainer');

        container.innerHTML = `

            <label class="price-option selected" onclick="selectOption(this)">

                <input type="radio" name="selected_price" value="${normalPrice}" data-type="จานเล็ก" checked>

                จานเล็ก <span class="price-val">${normalPrice.toFixed(2)} บาท</span>

            </label>

            <label class="price-option" onclick="selectOption(this)">

                <input type="radio" name="selected_price" value="${specialPrice}" data-type="จานใหญ่">

                จานใหญ่ <span class="price-val">${specialPrice.toFixed(2)} บาท</span>

            </label>

        `;

        document.getElementById('priceModal').style.display = 'block';

    }



    function selectOption(el) {

        document.querySelectorAll('.price-option').forEach(opt => opt.classList.remove('selected'));

        el.classList.add('selected');

        el.querySelector('input').checked = true;

    }



    function closePriceModal() { document.getElementById('priceModal').style.display = 'none'; }



    function confirmAddToCart() {

        const id = document.getElementById('modal_menu_id').value;

        const name = document.getElementById('modal_menu_name').value;

        const qty = document.getElementById('modal_qty').value;

        const note = document.getElementById('modal_note').value;

        const selectedRadio = document.querySelector('input[name="selected_price"]:checked');

        

        if(!selectedRadio) { alert('กรุณาเลือกราคา'); return; }



        const price = parseFloat(selectedRadio.value);

        const type = selectedRadio.getAttribute('data-type'); 



        addToCart(id, name, price, qty, note, type);

        closePriceModal();

    }



    function addToCart(id, name, price, qty, note, type) {

        const uniqueId = `${id}_${type}_${note}`;

        const existingItem = cart.find(item => item.uniqueId === uniqueId);



        if(existingItem) {

            existingItem.qty = parseInt(existingItem.qty) + parseInt(qty);

        } else {

            cart.push({

                uniqueId: uniqueId, menuId: id, name: name, price: price, qty: parseInt(qty), note: note, type: type 

            });

        }

        updateCartUI();

        alert(`เพิ่ม "${name} (${type})" ลงตะกร้าแล้ว!`);

        document.getElementById(`qty_${id}`).value = 1;

        document.getElementById(`note_${id}`).value = '';

    }



    // 3. CART DISPLAY

    function updateCartUI() {

        document.getElementById('cartCount').innerText = cart.length;

        const list = document.getElementById('cartList');

        list.innerHTML = '';

        let total = 0;



        cart.forEach((item, index) => {

            const itemTotal = item.price * item.qty;

            total += itemTotal;

            list.innerHTML += `

            <div class="cart-item">

                <div style="flex:1">

                    <div style="font-weight:600; color:var(--primary-color);">${item.name} (${item.type})</div>

                    <div style="font-size:12px; color:#666;">${item.note ? 'หมายเหตุ: '+item.note : ''}</div>

                    <div style="font-size:14px;">${item.price} x ${item.qty}</div>

                </div>

                <div style="text-align:right">

                    <div style="font-weight:bold;">${itemTotal.toFixed(2)}</div>

                    <button onclick="removeFromCart(${index})" style="background:none; border:none; color:red; cursor:pointer; font-size:12px;">ลบ</button>

                </div>

            </div>`;

        });

        document.getElementById('cartTotalDisplay').innerText = "รวม: " + total.toFixed(2) + " บาท";

        if(cart.length === 0) list.innerHTML = "<p style='text-align:center; color:#999;'>ตะกร้าว่างเปล่า</p>";

    }



    function removeFromCart(index) { cart.splice(index, 1); updateCartUI(); }

    function openCart() { document.getElementById('cartModal').style.display = 'block'; updateCartUI(); }

    function closeCart() { document.getElementById('cartModal').style.display = 'none'; }



    // 4. CHECKOUT

    function checkoutOrder() {

        if(cart.length === 0) { alert('ไม่มีสินค้าในตะกร้า'); return; }

        const table = document.getElementById('tableNumber').value;

        if(!table) { alert('กรุณาระบุหมายเลขโต๊ะ'); return; }



        const btn = document.querySelector('.btn-confirm');

        if(btn) { btn.innerText = 'กำลังบันทึก...'; btn.disabled = true; }



        let orderListText = "ส่งรายการอาหารเรียบร้อย!\n\n";

        orderListText += "โต๊ะ: " + table + "\n\n";

        cart.forEach(item => {

            orderListText += `- ${item.name} (${item.type}) x${item.qty}\n`;

        });



        fetch('index.php', {

            method: 'POST',

            headers: { 'Content-Type': 'application/json' },

            body: JSON.stringify({ table: table, cart: cart })

        })

        .then(response => response.json())

        .then(data => {

            if(data.status === 'success') {

                alert(orderListText); 

                cart = []; updateCartUI(); closeCart();

                document.getElementById('tableNumber').value = '';

            } else {

                alert("เกิดข้อผิดพลาด: " + data.message);

            }

        })

        .catch((error) => {

            console.error('Error:', error);

            alert("เกิดข้อผิดพลาดในการเชื่อมต่อ");

        })

        .finally(() => {

            if(btn) { btn.innerText = 'สั่งอาหาร'; btn.disabled = false; }

        });

    }



    window.onclick = function(event) {

        if (event.target == document.getElementById('priceModal')) closePriceModal();

        if (event.target == document.getElementById('cartModal')) closeCart();

    }

</script>



</body>

</html>