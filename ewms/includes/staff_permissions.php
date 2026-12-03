<?php
/**
 * Staff position permissions for station staff
 */

function getStaffPermissions($position) {
    $permissions = [
        'station_manager' => [
            'can_manage_staff' => true,
            'can_view_all_reports' => true,
            'can_edit_station_info' => true,
            'can_approve_processing' => true,
            'can_assign_tasks' => true,
            'can_view_financials' => true,
            'can_generate_reports' => true,
            'can_manage_inventory' => true,
            'can_contact_admin' => true,
            'can_register_dropoffs' => true,
            'can_process_items' => true,
            'can_view_assigned_pickups' => true,
        ],
        'supervisor' => [
            'can_manage_staff' => false,
            'can_view_all_reports' => true,
            'can_edit_station_info' => false,
            'can_approve_processing' => true,
            'can_assign_tasks' => true,
            'can_view_financials' => false,
            'can_generate_reports' => true,
            'can_manage_inventory' => true,
            'can_contact_admin' => true,
            'can_register_dropoffs' => true,
            'can_process_items' => true,
            'can_view_assigned_pickups' => true,
        ],
        'technician' => [
            'can_manage_staff' => false,
            'can_view_all_reports' => false,
            'can_edit_station_info' => false,
            'can_approve_processing' => false,
            'can_assign_tasks' => false,
            'can_view_financials' => false,
            'can_generate_reports' => false,
            'can_manage_inventory' => true,
            'can_contact_admin' => false,
            'can_register_dropoffs' => false,
            'can_process_items' => true,
            'can_view_assigned_pickups' => false,
        ],
        'receptionist' => [
            'can_manage_staff' => false,
            'can_view_all_reports' => false,
            'can_edit_station_info' => false,
            'can_approve_processing' => false,
            'can_assign_tasks' => false,
            'can_view_financials' => false,
            'can_generate_reports' => false,
            'can_manage_inventory' => false,
            'can_contact_admin' => false,
            'can_register_dropoffs' => true,
            'can_process_items' => false,
            'can_view_assigned_pickups' => false,
        ],
        'driver' => [
            'can_manage_staff' => false,
            'can_view_all_reports' => false,
            'can_edit_station_info' => false,
            'can_approve_processing' => false,
            'can_assign_tasks' => false,
            'can_view_financials' => false,
            'can_generate_reports' => false,
            'can_manage_inventory' => false,
            'can_contact_admin' => false,
            'can_register_dropoffs' => false,
            'can_process_items' => false,
            'can_view_assigned_pickups' => true,
        ],
        'staff' => [
            'can_manage_staff' => false,
            'can_view_all_reports' => false,
            'can_edit_station_info' => false,
            'can_approve_processing' => false,
            'can_assign_tasks' => false,
            'can_view_financials' => false,
            'can_generate_reports' => false,
            'can_manage_inventory' => false,
            'can_contact_admin' => false,
            'can_register_dropoffs' => false,
            'can_process_items' => false,
            'can_view_assigned_pickups' => false,
        ]
    ];
    
    return $permissions[$position] ?? $permissions['staff'];
}

function can($permission, $position) {
    $perms = getStaffPermissions($position);
    return isset($perms[$permission]) && $perms[$permission] === true;
}
?>