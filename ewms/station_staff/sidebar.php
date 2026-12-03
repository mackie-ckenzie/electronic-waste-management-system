<?php
// Ensure user and position are defined
if (!isset($user)) {
    $user = getUserById($_SESSION['user_id']);
}
if (!isset($position)) {
    $position = $user['position'] ?? 'staff';
}
// Get current page for active state
$current_page = basename($_SERVER['PHP_SELF']);
?>
<nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
    <div class="position-sticky pt-3">
        <div class="text-center text-white mb-4">
            <h5><?php echo APP_NAME; ?></h5>
            <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
            <?php if (isset($user['position']) && !empty($user['position'])): ?>
                <br>
                <small class="text-muted">
                    <?php 
                    $pos_icon = 'fas fa-user';
                    if ($position == 'station_manager') $pos_icon = 'fas fa-crown text-warning';
                    else if ($position == 'supervisor') $pos_icon = 'fas fa-clipboard-list text-info';
                    else if ($position == 'technician') $pos_icon = 'fas fa-tools text-primary';
                    else if ($position == 'receptionist') $pos_icon = 'fas fa-phone-alt text-success';
                    else if ($position == 'driver') $pos_icon = 'fas fa-truck text-danger';
                    ?>
                    <i class="<?php echo $pos_icon; ?>"></i>
                    <?php echo ucfirst(str_replace('_', ' ', $user['position'])); ?>
                </small>
            <?php endif; ?>
        </div>
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                </a>
            </li>
            
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'incoming_items.php' ? 'active' : ''; ?>" href="incoming_items.php">
                    <i class="fas fa-truck me-2"></i>Incoming Items
                </a>
            </li>
            
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'processing_history.php' ? 'active' : ''; ?>" href="processing_history.php">
                    <i class="fas fa-history me-2"></i>Processing History
                </a>
            </li>
            
            <?php if (can('can_view_all_reports', $position)): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'all_reports.php' ? 'active' : ''; ?>" href="all_reports.php">
                    <i class="fas fa-file-alt me-2"></i>All Reports
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (can('can_manage_staff', $position)): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'staff_management.php' ? 'active' : ''; ?>" href="staff_management.php">
                    <i class="fas fa-users me-2"></i>Staff Management
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (can('can_manage_inventory', $position)): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'inventory.php' ? 'active' : ''; ?>" href="inventory.php">
                    <i class="fas fa-boxes me-2"></i>Inventory
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (can('can_generate_reports', $position)): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'reports.php' ? 'active' : ''; ?>" href="reports.php">
                    <i class="fas fa-chart-bar me-2"></i>Reports
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (can('can_register_dropoffs', $position)): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'register_dropoff.php' ? 'active' : ''; ?>" href="register_dropoff.php">
                    <i class="fas fa-plus-circle me-2"></i>Register Drop-off
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (can('can_process_items', $position)): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'process_items.php' ? 'active' : ''; ?>" href="process_items.php">
                    <i class="fas fa-cogs me-2"></i>Process Items
                </a>
            </li>
            <?php endif; ?>
            
            <?php if (can('can_view_assigned_pickups', $position)): ?>
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'my_pickups.php' ? 'active' : ''; ?>" href="my_pickups.php">
                    <i class="fas fa-truck me-2"></i>My Pickups
                </a>
            </li>
            <?php endif; ?>
            
            <li class="nav-item">
                <a class="nav-link <?php echo $current_page == 'station_overview.php' ? 'active' : ''; ?>" href="station_overview.php">
                    <i class="fas fa-building me-2"></i>Station Overview
                </a>
            </li>
            
            <li class="nav-item">
                <a class="nav-link" href="../profile.php">
                    <i class="fas fa-user me-2"></i>Profile
                </a>
            </li>
            
            <li class="nav-item">
                <a class="nav-link" href="../logout.php">
                    <i class="fas fa-sign-out-alt me-2"></i>Logout
                </a>
            </li>
        </ul>
    </div>
</nav>