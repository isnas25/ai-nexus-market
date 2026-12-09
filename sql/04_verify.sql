USE ai_freelance_platform;

SELECT 'users' AS table_name, COUNT(*) AS row_count FROM users
UNION ALL
SELECT 'client_profiles' AS table_name, COUNT(*) AS row_count FROM client_profiles
UNION ALL
SELECT 'freelancer_profiles' AS table_name, COUNT(*) AS row_count FROM freelancer_profiles
UNION ALL
SELECT 'service_categories' AS table_name, COUNT(*) AS row_count FROM service_categories
UNION ALL
SELECT 'ai_skills' AS table_name, COUNT(*) AS row_count FROM ai_skills
UNION ALL
SELECT 'ai_services' AS table_name, COUNT(*) AS row_count FROM ai_services
UNION ALL
SELECT 'freelancer_skills' AS table_name, COUNT(*) AS row_count FROM freelancer_skills
UNION ALL
SELECT 'freelancer_services' AS table_name, COUNT(*) AS row_count FROM freelancer_services
UNION ALL
SELECT 'projects' AS table_name, COUNT(*) AS row_count FROM projects
UNION ALL
SELECT 'project_requirements' AS table_name, COUNT(*) AS row_count FROM project_requirements
UNION ALL
SELECT 'project_skills' AS table_name, COUNT(*) AS row_count FROM project_skills
UNION ALL
SELECT 'proposals' AS table_name, COUNT(*) AS row_count FROM proposals
UNION ALL
SELECT 'assignments' AS table_name, COUNT(*) AS row_count FROM assignments
UNION ALL
SELECT 'project_progress_updates' AS table_name, COUNT(*) AS row_count FROM project_progress_updates
UNION ALL
SELECT 'payments' AS table_name, COUNT(*) AS row_count FROM payments
UNION ALL
SELECT 'reviews' AS table_name, COUNT(*) AS row_count FROM reviews
UNION ALL
SELECT 'disputes' AS table_name, COUNT(*) AS row_count FROM disputes
UNION ALL
SELECT 'project_status_history' AS table_name, COUNT(*) AS row_count FROM project_status_history
UNION ALL
SELECT 'platform_settings' AS table_name, COUNT(*) AS row_count FROM platform_settings;

SELECT ROUTINE_TYPE, ROUTINE_NAME FROM information_schema.ROUTINES
WHERE ROUTINE_SCHEMA = DATABASE() ORDER BY ROUTINE_TYPE, ROUTINE_NAME;
SHOW TRIGGERS;
SHOW FULL TABLES WHERE Table_type = 'VIEW';
SELECT fn_project_paid_total(1) AS paid_total,
       fn_freelancer_average_rating(6) AS freelancer_rating;
CALL sp_list_freelancers_by_skill(1);
SELECT * FROM vw_payment_report LIMIT 10;
-- Optional write test on a fresh disposable dataset: CALL sp_accept_proposal(4, 6);
