-- ChoreBuddy seed data
-- Run with: mysql -u <user> -p chorebuddy < database/seed.sql

SET NAMES utf8mb4;
START TRANSACTION;

-- Clear tables (respect FK order)
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE chore_reports;
TRUNCATE TABLE chore_completions;
TRUNCATE TABLE family_chores;
TRUNCATE TABLE global_chores;
TRUNCATE TABLE users;
TRUNCATE TABLE families;
SET FOREIGN_KEY_CHECKS = 1;

-- Families
INSERT INTO families (family_name, join_code) VALUES ('Parker Family', 'PRKR2025');
SET @parker_family_id := LAST_INSERT_ID();

INSERT INTO families (family_name, join_code) VALUES ('Rivera Family', 'RIVR2025');
SET @rivera_family_id := LAST_INSERT_ID();

INSERT INTO families (family_name, join_code) VALUES ('Nguyen Family', 'NGYN2025');
SET @nguyen_family_id := LAST_INSERT_ID();

-- Users
INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('admin', 'admin@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'admin', NULL);
SET @admin_id := LAST_INSERT_ID();

-- Parker family users
INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('parker_parent', 'parent@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'family_owner', @parker_family_id);
SET @parker_owner_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('parker_manager', 'manager@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'family_manager', @parker_family_id);
SET @parker_manager_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('parker_child', 'child@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'member', @parker_family_id);
SET @parker_member_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('parker_preteen', 'preteen@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'member', @parker_family_id);
SET @parker_member_two_id := LAST_INSERT_ID();

UPDATE families SET owner_user_id = @parker_owner_id WHERE family_id = @parker_family_id;

-- Rivera family users
INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('rivera_parent', 'rivera.parent@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'family_owner', @rivera_family_id);
SET @rivera_owner_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('rivera_manager', 'rivera.manager@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'family_manager', @rivera_family_id);
SET @rivera_manager_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('rivera_teen', 'rivera.teen@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'member', @rivera_family_id);
SET @rivera_teen_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('rivera_kid', 'rivera.kid@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'member', @rivera_family_id);
SET @rivera_child_id := LAST_INSERT_ID();

UPDATE families SET owner_user_id = @rivera_owner_id WHERE family_id = @rivera_family_id;

-- Nguyen family users
INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('nguyen_parent', 'nguyen.parent@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'family_owner', @nguyen_family_id);
SET @nguyen_owner_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('nguyen_manager', 'nguyen.manager@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'family_manager', @nguyen_family_id);
SET @nguyen_manager_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('nguyen_student', 'nguyen.student@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'member', @nguyen_family_id);
SET @nguyen_member_id := LAST_INSERT_ID();

INSERT INTO users (username, email, password_hash, role, family_id)
VALUES ('nguyen_grandparent', 'nguyen.grandparent@chorebuddy.test', '$2y$10$3k2RxkIapWjKNVGU0cq.sOPh5m92VA62ac0PrtAuKixVqAXMNg9ae', 'member', @nguyen_family_id);
SET @nguyen_grandparent_id := LAST_INSERT_ID();

UPDATE families SET owner_user_id = @nguyen_owner_id WHERE family_id = @nguyen_family_id;

-- Global chores (mix of statuses)
INSERT INTO global_chores (title, description, default_points, status, published_by_user_id)
VALUES ('Tidy Living Room', 'Straighten pillows, pick up toys, vacuum rug.', 15, 'pending', @parker_owner_id);
SET @global_pending := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id, approved_by_admin_id)
VALUES ('Dish Duty', 'Load, run, and unload dishwasher.', 20, 'approved', @parker_owner_id, @admin_id);
SET @global_dishes := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id, approved_by_admin_id)
VALUES ('Laundry Helper', 'Fold and put away a basket of laundry.', 25, 'approved', @parker_owner_id, @admin_id);
SET @global_laundry := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id, approved_by_admin_id)
VALUES ('Pet Care Patrol', 'Feed, water, and brush family pets.', 10, 'approved', @parker_manager_id, @admin_id);
SET @global_petcare := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id)
VALUES ('Garden Watering', 'Water front yard plants and note any weeds.', 12, 'pending', @parker_manager_id);
SET @global_garden := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id, approved_by_admin_id)
VALUES ('Homework Review', 'Check planners and sign homework logs.', 18, 'rejected', @parker_owner_id, @admin_id);
SET @global_homework := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id, approved_by_admin_id)
VALUES ('Morning Bed Reset', 'Make beds and tidy nightstands.', 15, 'approved', @rivera_owner_id, @admin_id);
SET @global_morning_beds := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id)
VALUES ('Bathroom Refresh', 'Wipe counters, mirrors, and replace towels.', 16, 'pending', @rivera_manager_id);
SET @global_bathroom := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id, approved_by_admin_id)
VALUES ('Grocery Helper', 'Inventory pantry and stage reusable bags.', 14, 'approved', @nguyen_owner_id, @admin_id);
SET @global_grocery := LAST_INSERT_ID();

INSERT INTO global_chores (title, description, default_points, status, published_by_user_id)
VALUES ('Recycling Sort', 'Separate cardboard, plastic, and glass for pickup.', 11, 'pending', @nguyen_member_id);
SET @global_recycling := LAST_INSERT_ID();

-- Parker family chores
INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@parker_family_id, @global_dishes, 'Evening Dishes', 'Handle dishes after dinner.', 'daily', 20, @parker_owner_id, @parker_member_id);
SET @parker_chore_dishes := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@parker_family_id, NULL, 'Trash & Recycling', 'Take bins to the curb every Tuesday.', 'weekly', 15, @parker_owner_id, NULL);
SET @parker_chore_trash := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@parker_family_id, @global_laundry, 'Laundry Rotation', 'Sort loads and swap washer/dryer cycles.', 'weekly', 25, @parker_manager_id, @parker_manager_id);
SET @parker_chore_laundry := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@parker_family_id, @global_petcare, 'Pet Patrol (Evenings)', 'Feed the dog, refresh water, brush if needed.', 'daily', 12, @parker_manager_id, @parker_member_two_id);
SET @parker_chore_petcare := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@parker_family_id, @global_garden, 'Garden Watering Shift', 'Water veggies and note pest issues.', 'weekly', 12, @parker_manager_id, NULL);
SET @parker_chore_garden := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@parker_family_id, NULL, 'Homework HQ', 'Check math assignments and sign planners.', 'daily', 18, @parker_owner_id, @parker_owner_id);
SET @parker_chore_homework := LAST_INSERT_ID();

-- Rivera family chores
INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@rivera_family_id, @global_dishes, 'Breakfast Dishes', 'Quick clean after the morning rush.', 'daily', 18, @rivera_owner_id, @rivera_teen_id);
SET @rivera_chore_dishes := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@rivera_family_id, @global_morning_beds, 'Bedroom Reset', 'Make beds and gather laundry.', 'daily', 15, @rivera_owner_id, @rivera_child_id);
SET @rivera_chore_beds := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@rivera_family_id, @global_bathroom, 'Bathroom Refresh', 'Counters, mirror, fresh towels.', 'weekly', 16, @rivera_manager_id, @rivera_manager_id);
SET @rivera_chore_bathroom := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@rivera_family_id, NULL, 'Soccer Gear Prep', 'Pack cleats, shin guards, and water bottles.', 'weekly', 14, @rivera_owner_id, @rivera_owner_id);
SET @rivera_chore_soccer := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@rivera_family_id, @global_grocery, 'Pantry Patrol', 'Log snacks that are running low.', 'weekly', 14, @rivera_manager_id, @rivera_manager_id);
SET @rivera_chore_grocery := LAST_INSERT_ID();

-- Nguyen family chores
INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@nguyen_family_id, @global_grocery, 'Weeknight Meal Prep', 'Marinate proteins and chop veggies.', 'weekly', 16, @nguyen_owner_id, @nguyen_owner_id);
SET @nguyen_chore_meals := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@nguyen_family_id, NULL, 'Tech-Free Reset', 'Collect devices and plug in downstairs.', 'daily', 10, @nguyen_manager_id, @nguyen_member_id);
SET @nguyen_chore_tech := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@nguyen_family_id, @global_recycling, 'Recycling Sort', 'Flatten boxes and bundle paper.', 'weekly', 11, @nguyen_manager_id, @nguyen_member_id);
SET @nguyen_chore_recycling := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@nguyen_family_id, @global_petcare, 'Pet Care Patrol (AM)', 'Feed the cat and clean litter scoop.', 'daily', 12, @nguyen_manager_id, @nguyen_grandparent_id);
SET @nguyen_chore_petcare := LAST_INSERT_ID();

INSERT INTO family_chores (family_id, global_chore_id, title, description, frequency, points, created_by_user_id, assigned_to_user_id)
VALUES (@nguyen_family_id, @global_garden, 'Garden Maintenance', 'Water balcony herbs and trim leaves.', 'weekly', 12, @nguyen_owner_id, @nguyen_manager_id);
SET @nguyen_chore_garden := LAST_INSERT_ID();

-- Completions
INSERT INTO chore_completions (family_chore_id, user_id, completed_date, completed_at, notes)
VALUES
    (@parker_chore_dishes, @parker_member_id, CURDATE(), NOW(), 'Finished on time.'),
    (@parker_chore_trash, @parker_owner_id, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY), 'Bins out before 7pm.'),
    (@parker_chore_laundry, @parker_manager_id, DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), 'Whites done and folded.'),
    (@parker_chore_petcare, @parker_member_two_id, CURDATE(), DATE_SUB(NOW(), INTERVAL 2 HOUR), 'Brushed the dog and refilled food.'),
    (@parker_chore_homework, @parker_owner_id, DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), 'Spot-checked math homework.'),
    (@rivera_chore_dishes, @rivera_teen_id, CURDATE(), DATE_SUB(NOW(), INTERVAL 1 HOUR), 'Morning dishes handled.'),
    (@rivera_chore_beds, @rivera_child_id, DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY), 'Needed reminder but finished.'),
    (@rivera_chore_bathroom, @rivera_manager_id, DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY), 'Counters sparkling.'),
    (@rivera_chore_soccer, @rivera_owner_id, DATE_SUB(CURDATE(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 4 DAY), 'Gear packed for tournament.'),
    (@rivera_chore_grocery, @rivera_manager_id, DATE_SUB(CURDATE(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY), 'Pantry items logged.'),
    (@nguyen_chore_meals, @nguyen_owner_id, CURDATE(), DATE_SUB(NOW(), INTERVAL 45 MINUTE), 'Pho stock prepped.'),
    (@nguyen_chore_tech, @nguyen_member_id, CURDATE(), DATE_SUB(NOW(), INTERVAL 30 MINUTE), 'All tablets charging.'),
    (@nguyen_chore_recycling, @nguyen_member_id, CURDATE(), NOW(), 'Sorted glass and paper.'),
    (@nguyen_chore_petcare, @nguyen_grandparent_id, CURDATE(), DATE_SUB(NOW(), INTERVAL 15 MINUTE), 'Cat fed and petted.'),
    (@nguyen_chore_garden, @nguyen_manager_id, DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY), 'Watered herbs and trimmed leaves.');

-- Reports
INSERT INTO chore_reports (global_chore_id, reporter_user_id, reason, status)
VALUES
    (@global_pending, @parker_owner_id, 'Needs admin review before publishing.', 'open'),
    (@global_garden, @parker_manager_id, 'Waiting for seasonal approval.', 'open'),
    (@global_bathroom, @rivera_manager_id, 'Would like admin feedback on supply list.', 'in_review'),
    (@global_recycling, @nguyen_member_id, 'Requesting approval to share recycling template.', 'open');

COMMIT;
