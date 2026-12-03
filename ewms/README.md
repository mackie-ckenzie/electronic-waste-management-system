# E-Waste Management System (EWMS)

The E-Waste Management System (EWMS) is a comprehensive web-based platform designed to facilitate the proper disposal, collection, and recycling of electronic waste. The system connects households with recycling agents, e-waste drop-off stations, station staff, and recognized recycling processing vendors.

## Features
- **Households (Users):** Can register, find nearby drop-off locations, report e-waste for pickup, and track their recycling history while earning reward points.
- **Agents:** Handlers and drivers who collect reported e-waste from households and deliver them to designated stations. 
- **Station Staff:** Manage drop-off station inventories, confirm agent deliveries, and oversee day-to-day operations at the recycling stations.
- **Recyclers (Vendors):** Registered organizations that process e-waste received from stations.
- **Administrators:** Oversee the entire system, manage users, configure settings, and view system-wide operations and metrics.

## Setup Instructions
1. Clone or copy the project into your local server environment (e.g., `xampp/htdocs/ewms`).
2. Ensure you have a MySQL database set up for the project.
3. Import the system schema from `database_schema.sql` (if not done via initial configuration).
4. **Seed the database** with sample data to test out different roles. To seed the data, run:
   ```bash
   php seed_database.php
   ```
   Or visit `http://localhost/ewms/seed_database.php` in your browser. This will truncate the tables and populate them with over 15 sample entries across different roles, testing statuses, and categories.

## Demo Login Credentials

The `seed_database.php` script provides realistic user profiles for each role in the system. Use the credentials below to log in and explore the functionalities available to different user types.

**Password for all users:** `password123`

### 1. System Administrator
- **Username:** `admin`
- Email: `admin@ewms.co.ke`

### 2. Households (Users)
- **Username:** `house1` (Joseph Kamau)
- **Username:** `house2` (Mary Wambui)
- **Username:** `house3` (Kevin Otieno)
- **Username:** `house4` (David Mutuku)
- **Username:** `house5` (Alice Njeri)

### 3. Collection Agents
- **Username:** `agent1` (Peter Driver)
- **Username:** `agent2` (James Collector)
- **Username:** `agent3` (Paul Transporter)
- **Username:** `agent4` (Simon Pickups)
- **Username:** `agent5` (Geoffrey Logistics)

### 4. Station Staff
- **Username:** `staff1` (Lucy Westlands - Station Supervisor)
- **Username:** `staff2` (Brian Industrial - Inventory Clerk)

### 5. Recyclers (Vendors)
- **Username:** `recycler1` (EcoTech Processors Ltd)
- **Username:** `recycler2` (Green Cycle Solutions)

---
*Please note that these credentials are for demonstration and testing purposes. Ensure you change them for production deployment.*
