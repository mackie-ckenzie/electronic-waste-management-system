<?php
// seed_database.php
require_once 'includes/config.php';
require_once 'includes/db_connection.php';

try {
    $db = getDB();
    
    // Clear existing data (in correct order to prevent FK constraints issues)
    echo "Clearing existing data...\n";
    $db->query("SET FOREIGN_KEY_CHECKS = 0;");
    $tables = [
        'inventory_log', 'station_inventory', 'contact_messages', 'password_resets', 
        'referrals', 'station_reviews', 'agent_ratings', 'system_ratings', 
        'points_history', 'user_points', 'system_logs', 'processing_outcomes', 
        'assignments', 'e_waste_reports', 'station_services', 'users', 'recycling_stations', 'categories'
    ];
    foreach($tables as $t) {
        $db->query("TRUNCATE TABLE $t;");
    }
    $db->query("SET FOREIGN_KEY_CHECKS = 1;");

    // 1. Seed Categories
    echo "Seeding Categories...\n";
    $categories = [
        ['Computers & Laptops', 'Desktops, laptops, servers, mainframes', 'Medium'],
        ['Mobile Devices', 'Smartphones, tablets, e-readers', 'Medium'],
        ['Batteries', 'Lithium-ion, lead-acid, alkaline', 'Critical'],
        ['Monitors & Displays', 'CRT, LCD, LED monitors and TVs', 'High'],
        ['Networking Equipment', 'Routers, switches, modems', 'Low'],
        ['Small Appliances', 'Microwaves, toasters, kettles', 'Low'],
        ['Large Appliances', 'Refrigerators, washing machines', 'High']
    ];
    $catStmt = $db->prepare("INSERT INTO categories (category_name, description, hazard_level) VALUES (?, ?, ?)");
    foreach ($categories as $c) {
        $catStmt->bind_param("sss", $c[0], $c[1], $c[2]);
        $catStmt->execute();
    }
    
    // 2. Seed Stations (Nairobi context)
    echo "Seeding Stations...\n";
    $stations = [
        ['Westlands Eco Hub', 'NRB001', 'Main processing plant for Westlands area', 'Waiyaki Way, Westlands, Nairobi', '0700111222', 'westlands@ewms.co.ke', 'https://westlands.ewms.co.ke', 'Mon-Sat 8am-6pm', 'John Doe', '0711123456', 'johndoe@ewms.co.ke', 5000, -1.2644, 36.8043, 'active'],
        ['Kilimani Drop-off', 'NRB002', 'Convenient drop-off point for Kilimani residents', 'Argwings Kodhek Rd, Kilimani', '0700222333', 'kilimani@ewms.co.ke', null, 'Mon-Fri 9am-5pm', 'Jane Smith', '0722234567', 'janesmith@ewms.co.ke', 2000, -1.2882, 36.7876, 'active'],
        ['Industrial Area Plant', 'NRB003', 'Heavy machinery and large scale processing', 'Enterprise Rd, Industrial Area', '0700333444', 'industrial@ewms.co.ke', null, '24/7', 'Mike Johnson', '0733345678', 'mikej@ewms.co.ke', 20000, -1.3094, 36.8624, 'active'],
        ['Karen Recycling Center', 'NRB004', 'Serving the Karen and Langa\'ta community', 'Langata Rd, Karen', '0700444555', 'karen@ewms.co.ke', null, 'Mon-Sat 8am-5pm', 'Sarah Williams', '0744456789', 'sarahw@ewms.co.ke', 3000, -1.3204, 36.7088, 'active'],
        ['Eastleigh E-Waste Depot', 'NRB005', 'Collection center for Eastleigh and environs', 'First Ave, Eastleigh', '0700555666', 'eastleigh@ewms.co.ke', null, 'Mon-Sun 8am-8pm', 'Ahmed Ali', '0755567890', 'ahmeda@ewms.co.ke', 4000, -1.2778, 36.8483, 'active']
    ];
    $stStmt = $db->prepare("INSERT INTO recycling_stations (station_name, station_code, description, address, phone, email, website, operating_hours, manager_name, manager_phone, manager_email, capacity, latitude, longitude, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($stations as $s) {
        $stStmt->bind_param("sssssssssssidds", $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6], $s[7], $s[8], $s[9], $s[10], $s[11], $s[12], $s[13], $s[14]);
        $stStmt->execute();
    }

    // 3. Seed Users
    echo "Seeding Users...\n";
    $defaultPass = password_hash('password123', PASSWORD_DEFAULT);
    
    // We will create: 1 Admin, 5 Households, 5 Agents, 2 Staff, 2 Recyclers (15 Total)
    $usersData = [
        ['admin', 'admin@ewms.co.ke', 'System Administrator', '0700000000', 'HQ, Nairobi', 'admin', 'approved', null, null, null],
        ['house1', 'kamau@example.com', 'Joseph Kamau', '0712345601', 'Kileleshwa, Nairobi', 'household', 'approved', null, null, null],
        ['house2', 'wambui@example.com', 'Mary Wambui', '0712345602', 'South B, Nairobi', 'household', 'approved', null, null, null],
        ['house3', 'otieno@example.com', 'Kevin Otieno', '0712345603', 'Roysambu, Nairobi', 'household', 'approved', null, null, null],
        ['house4', 'mutuku@example.com', 'David Mutuku', '0712345604', 'Embakasi, Nairobi', 'household', 'approved', null, null, null],
        ['house5', 'njeri@example.com', 'Alice Njeri', '0712345605', 'Parklands, Nairobi', 'household', 'approved', null, null, null],
        ['agent1', 'agent1@ewms.co.ke', 'Peter Driver', '0722345611', 'Nairobi Route 1', 'agent', 'approved', null, null, null],
        ['agent2', 'agent2@ewms.co.ke', 'James Collector', '0722345612', 'Nairobi Route 2', 'agent', 'approved', null, null, null],
        ['agent3', 'agent3@ewms.co.ke', 'Paul Transporter', '0722345613', 'Nairobi Route 3', 'agent', 'approved', null, null, null],
        ['agent4', 'agent4@ewms.co.ke', 'Simon Pickups', '0722345614', 'Nairobi Route 4', 'agent', 'approved', null, null, null],
        ['agent5', 'agent5@ewms.co.ke', 'Geoffrey Logistics', '0722345615', 'Nairobi Route 5', 'agent', 'approved', null, null, null],
        ['staff1', 'staff1@ewms.co.ke', 'Lucy Westlands', '0732345621', 'Westlands', 'staff', 'approved', 1, 'Station Supervisor', 'EMP001'],
        ['staff2', 'staff2@ewms.co.ke', 'Brian Industrial', '0732345622', 'Industrial Area', 'staff', 'approved', 3, 'Inventory Clerk', 'EMP002'],
        ['recycler1', 'recycler1@vendor.com', 'EcoTech Processors Ltd', '0742345631', 'Athi River', 'recycler', 'approved', null, null, null],
        ['recycler2', 'recycler2@vendor.com', 'Green Cycle Solutions', '0742345632', 'Thika', 'recycler', 'approved', null, null, null],
    ];

    $uStmt = $db->prepare("INSERT INTO users (username, email, password_hash, full_name, phone, address, user_type, approval_status, station_id, position, employee_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    foreach ($usersData as $u) {
        $uStmt->bind_param("ssssssssiss", $u[0], $u[1], $defaultPass, $u[2], $u[3], $u[4], $u[5], $u[6], $u[7], $u[8], $u[9]);
        $uStmt->execute();
    }
    
    // 4. Update Admin logic (Ensure points)
    $db->query("INSERT INTO user_points (user_id, total_points, lifetime_points) SELECT user_id, 100, 100 FROM users WHERE user_type = 'household'");

    // 5. Seed Station Services
    echo "Seeding Station Services...\n";
    $ssStmt = $db->prepare("INSERT INTO station_services (station_id, category_id, accepts, price_per_kg) VALUES (?, ?, 'Yes', 15.0)");
    for ($s = 1; $s <= 5; $s++) {
        for ($c = 1; $c <= 7; $c++) {
            $ssStmt->bind_param("ii", $s, $c);
            $ssStmt->execute();
        }
    }

    // 6. Seed E-Waste Reports
    echo "Seeding E-Waste Reports...\n";
    $households = [2, 3, 4, 5, 6];
    $reports = [];
    $repStmt = $db->prepare("INSERT INTO e_waste_reports (user_id, station_id, category_id, quantity, quantity_unit, description, pickup_address, preferred_date, status) VALUES (?, ?, ?, ?, 'kg', ?, ?, ?, ?)");
    
    // Statuses we want to include: completed, in_progress/assigned, pending
    for ($i = 0; $i < 15; $i++) {
        $uid = $households[array_rand($households)];
        $sid = rand(1, 5);
        $cid = rand(1, 7);
        $qty = rand(5, 50);
        $desc = "Old electronics batch " . ($i + 1);
        $addr = "Location " . $uid . ", Street " . rand(1, 10);
        $date = date('Y-m-d', strtotime('+' . rand(-10, 10) . ' days'));
        
        $status = 'pending';
        if ($i < 8) $status = 'completed';
        elseif ($i < 12) $status = 'assigned';
        
        $repStmt->bind_param("iiidssss", $uid, $sid, $cid, $qty, $desc, $addr, $date, $status);
        $repStmt->execute();
        $reports[] = ['id' => $db->insert_id, 'status' => $status];
    }

    // 7. Seed Assignments
    echo "Seeding Assignments...\n";
    $agents = [7, 8, 9, 10, 11];
    $assStmt = $db->prepare("INSERT INTO assignments (report_id, station_id, agent_id, assigned_by, status, scheduled_date) VALUES (?, ?, ?, 1, ?, ?)");
    
    $completedAssignments = [];
    foreach ($reports as $r) {
        if ($r['status'] == 'completed' || $r['status'] == 'assigned') {
            $aid = $agents[array_rand($agents)];
            $assStatus = ($r['status'] == 'completed') ? 'completed' : 'in_progress';
            $date = date('Y-m-d', strtotime('+1 day'));
            
            // Assume random station
            $sid = rand(1, 5);
            $assStmt->bind_param("iiiss", $r['id'], $sid, $aid, $assStatus, $date);
            $assStmt->execute();
            if ($assStatus == 'completed') {
                $completedAssignments[] = $db->insert_id;
            }
        }
    }

    // 8. Seed Processing Outcomes
    echo "Seeding Processing Outcomes...\n";
    $recyclers = [14, 15];
    $poStmt = $db->prepare("INSERT INTO processing_outcomes (assignment_id, recycler_id, processing_method, weight_processed, recyclable_material, hazardous_material) VALUES (?, ?, 'Standard Shredding', ?, ?, ?)");
    foreach ($completedAssignments as $aid) {
        $rid = $recyclers[array_rand($recyclers)];
        $weight = rand(10, 50);
        $recyc = $weight * 0.8;
        $haz = $weight * 0.2;
        $poStmt->bind_param("iiddd", $aid, $rid, $weight, $recyc, $haz);
        $poStmt->execute();
    }

    echo "Database successfully seeded with 15+ rich entries across major tables!\n";
    echo "You can login with any user e.g. username: 'admin', 'house1', 'agent1', 'staff1', 'recycler1' and password: 'password123'\n";

} catch (Exception $e) {
    die("Database seeding failed: " . $e->getMessage() . "\n");
}
?>
