-- ============================================================================
-- PUSL2019 Assessment 1 (C1) - AI Projects and Services Freelancing Platform
-- File: sql/03_seed_data.sql
-- Purpose: Safe coursework seed data covering all 6 AI domains and workflows.
-- Note: Run `php scripts/setup_demo.php` after importing to set secure bcrypt
--       password hashes for all demo accounts via PHP password_hash().
-- ============================================================================

USE ai_freelance_platform;

SET NAMES utf8mb4;

-- Guard against duplicate seeding on non-empty users table
-- Note: Intended for fresh database initialization after 01_schema.sql and 02_routines_views.sql.

-- ----------------------------------------------------------------------------
-- 1. Platform Settings
-- ----------------------------------------------------------------------------
INSERT INTO platform_settings (setting_key, setting_value, description) VALUES
('platform_name', 'AI Nexus Market', 'Public display name of the freelancing platform'),
('currency_code', 'LKR', 'Single documented platform currency used across all monetary amounts'),
('commission_rate_percent', '10.00', 'Default platform commission percentage applied to newly recorded payments')
ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value);

-- ----------------------------------------------------------------------------
-- 2. Service Categories (6 core AI domains)
-- ----------------------------------------------------------------------------
INSERT INTO service_categories (id, name, description, is_active) VALUES
(1, 'Machine Learning', 'Supervised and unsupervised predictive models, tabular ML, and feature engineering.', 1),
(2, 'Deep Learning', 'Neural network architectures, custom model training, and GPU inference optimization.', 1),
(3, 'Natural Language Processing', 'Text classification, entity extraction, summarization, and conversational pipelines.', 1),
(4, 'Computer Vision', 'Object detection, image segmentation, OCR, and video analytics systems.', 1),
(5, 'Generative AI', 'LLM integration, RAG assistants, prompt engineering, and fine-tuned foundation models.', 1),
(6, 'Data Analytics', 'Exploratory analytics, forecasting, KPI pipelines, and statistical modeling.', 1);

-- ----------------------------------------------------------------------------
-- 3. AI Skills
-- ----------------------------------------------------------------------------
INSERT INTO ai_skills (id, name, description, is_active) VALUES
(1, 'Python & Scientific Stack', 'NumPy, Pandas, SciPy, and production Python engineering.', 1),
(2, 'Scikit-learn & XGBoost', 'Classical ML pipelines, gradient boosting, and cross-validation.', 1),
(3, 'PyTorch', 'Custom deep learning architectures, training loops, and TorchScript.', 1),
(4, 'TensorFlow & Keras', 'Deep neural networks, TF Serving, and TFLite deployment.', 1),
(5, 'Hugging Face Transformers', 'Pretrained transformer fine-tuning, tokenization, and inference.', 1),
(6, 'OpenCV & YOLO', 'Real-time image processing, object detection, and tracking.', 1),
(7, 'LangChain & RAG', 'Retrieval-augmented generation, vector search, and agent orchestration.', 1),
(8, 'LLM Fine-Tuning (LoRA/PEFT)', 'Parameter-efficient domain adaptation of open-weight LLMs.', 1),
(9, 'SQL & Data Warehousing', 'Analytical SQL, schema design, and feature store queries.', 1),
(10, 'Time-Series Forecasting', 'Prophet, ARIMA, and temporal deep learning forecasting.', 1),
(11, 'MLOps & FastAPI', 'Model packaging, REST inference APIs, Docker, and monitoring.', 1),
(12, 'SpaCy & NLP Pipelines', 'Named entity recognition, syntactic parsing, and text preprocessing.', 1);

-- ----------------------------------------------------------------------------
-- 4. AI Services
-- ----------------------------------------------------------------------------
INSERT INTO ai_services (id, category_id, name, description, base_price, is_active) VALUES
(1, 1, 'Predictive Modeling & Churn Classification', 'End-to-end tabular ML models for customer churn, risk scoring, and classification.', 1200.00, 1),
(2, 1, 'Recommendation Engine Development', 'Collaborative and hybrid recommendation pipelines for digital products.', 1800.00, 1),
(3, 2, 'Custom Neural Network Prototyping', 'Design and training of custom PyTorch or TensorFlow deep learning models.', 2200.00, 1),
(4, 3, 'Document Extraction & NLP Classification', 'Automated parsing, sentiment analysis, and named entity extraction for text.', 1400.00, 1),
(5, 4, 'Object Detection & Visual Inspection', 'Computer vision models for quality control, tracking, and defect detection.', 2400.00, 1),
(6, 5, 'Enterprise RAG Knowledge Assistant', 'Private retrieval-augmented generation assistant over internal documents.', 2600.00, 1),
(7, 5, 'Domain LLM Fine-Tuning & Evaluation', 'Fine-tuning open-weight language models with structured evaluation benchmarks.', 2800.00, 1),
(8, 6, 'Demand Forecasting & Analytics Pipeline', 'Statistical and ML time-series forecasting with clean reporting outputs.', 1100.00, 1),
(9, 6, 'Legacy Rule-Based Scoring Migration', 'Deprecated starter service preserved for historical project references.', 900.00, 0);

-- ----------------------------------------------------------------------------
-- 5. Demo Users (passwords initialized by scripts/setup_demo.php)
-- ----------------------------------------------------------------------------
INSERT INTO users (id, email, password_hash, full_name, role, account_status, created_at) VALUES
(1, 'admin@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Claire Vance', 'admin', 'Active', '2026-08-15 09:00:00'),
(2, 'manager@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Marcus Sterling', 'manager', 'Active', '2026-08-15 09:05:00'),
(3, 'client1@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Elena Rostova', 'client', 'Active', '2026-09-01 10:00:00'),
(4, 'client2@ainexus.local', 'DEMO_SETUP_REQUIRED', 'David Chen', 'client', 'Active', '2026-09-05 11:30:00'),
(5, 'client3@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Nadia Patel', 'client', 'Active', '2026-10-02 14:15:00'),
(6, 'freelancer1@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Aiden Brooks', 'freelancer', 'Active', '2026-09-01 12:00:00'),
(7, 'freelancer2@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Priya Nair', 'freelancer', 'Active', '2026-09-03 15:20:00'),
(8, 'freelancer3@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Lucas Meyer', 'freelancer', 'Active', '2026-09-10 09:45:00'),
(9, 'freelancer4@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Sofia Alvarez', 'freelancer', 'Active', '2026-10-01 16:00:00');

-- Client Profiles
INSERT INTO client_profiles (user_id, client_type, organization_name, industry, website_url, bio, location) VALUES
(3, 'Organization', 'FinSight Analytics Ltd', 'FinTech & Banking', 'https://finsight.example.com', 'Mid-sized financial technology company building automated risk and document intelligence tools.', 'London, UK'),
(4, 'Organization', 'VeloMed Diagnostics', 'Healthcare Technology', 'https://velomed.example.com', 'Clinical workflow startup integrating computer vision and NLP triage assistants.', 'Manchester, UK'),
(5, 'Individual', NULL, 'Retail Consulting', 'https://nadiapatel.example.com', 'Independent retail operations advisor commissioning demand forecasting prototypes.', 'Bristol, UK');

-- Freelancer Profiles
INSERT INTO freelancer_profiles (user_id, headline, bio, years_experience, portfolio_url, hourly_rate, availability_status) VALUES
(6, 'Senior ML & Generative AI Engineer', 'Specializing in production RAG systems, LLM evaluation, and Scikit-learn/XGBoost predictive pipelines.', 6, 'https://github.com/aidenbrooks-ai', 85.00, 'Available'),
(7, 'Deep Learning & Computer Vision Specialist', 'Building PyTorch object detection, medical imaging segmentation, and edge ONNX deployments.', 5, 'https://priyanair.dev', 80.00, 'Available'),
(8, 'NLP & Transformer Solutions Architect', 'Experienced in Hugging Face fine-tuning, SpaCy entity pipelines, and multilingual text analytics.', 4, 'https://lucasmeyer-nlp.example.com', 70.00, 'Busy'),
(9, 'Data Analytics & Forecasting Consultant', 'Delivering time-series demand forecasting, SQL warehouse modeling, and ML decision pipelines.', 3, 'https://sofiaanalytics.example.com', 60.00, 'Available');

-- Freelancer Skills
INSERT INTO freelancer_skills (freelancer_id, skill_id, proficiency_level) VALUES
(6, 1, 'Expert'), (6, 2, 'Expert'), (6, 7, 'Expert'), (6, 8, 'Advanced'), (6, 11, 'Advanced'),
(7, 1, 'Expert'), (7, 3, 'Expert'), (7, 4, 'Advanced'), (7, 6, 'Expert'), (7, 11, 'Intermediate'),
(8, 1, 'Advanced'), (8, 5, 'Expert'), (8, 7, 'Advanced'), (8, 12, 'Expert'),
(9, 1, 'Advanced'), (9, 2, 'Advanced'), (9, 9, 'Expert'), (9, 10, 'Expert');

-- Freelancer Services
INSERT INTO freelancer_services (freelancer_id, service_id, custom_rate, notes) VALUES
(6, 1, 1300.00, 'Includes SHAP explainability report and FastAPI endpoint.'),
(6, 6, 2500.00, 'End-to-end RAG with citation verification and evaluation harness.'),
(6, 7, 2900.00, 'LoRA fine-tuning with automated benchmark comparison.'),
(7, 3, 2100.00, 'PyTorch architecture design with reproducible training scripts.'),
(7, 5, 2400.00, 'YOLOv8 / OpenCV pipeline with precision-recall evaluation.'),
(8, 4, 1450.00, 'Custom NER and document classification with confidence thresholds.'),
(8, 6, 2450.00, 'Semantic search and conversational QA over domain PDFs.'),
(9, 1, 1150.00, 'Customer retention and scoring models with SQL integration.'),
(9, 8, 1050.00, 'Multi-horizon demand forecasting with seasonality diagnostics.');

-- ----------------------------------------------------------------------------
-- 6. Projects (covering Completed, In Progress, Open, and Draft across months)
-- ----------------------------------------------------------------------------
INSERT INTO projects (id, client_id, service_id, listing_type, title, description, budget, deadline, status, created_at) VALUES
(1, 3, 1, 'AI Project', 'SME Loan Default Prediction Model',
 'Build a calibrated binary classification pipeline to predict 90-day loan delinquency from historical repayment and cashflow features.',
 1600.00, '2026-10-25', 'Completed', '2026-09-10 09:30:00'),

(2, 4, 5, 'AI Project', 'Automated Lab Vial Defect Inspection',
 'Develop a computer vision inspection pipeline to detect cracked caps and misaligned labels on conveyor camera frames.',
 2500.00, '2026-11-20', 'Completed', '2026-10-04 14:00:00'),

(3, 3, 6, 'Service Request', 'Compliance Policy RAG Assistant',
 'Configure a retrieval-augmented generation assistant over 400 internal compliance PDFs with strict source citations.',
 2800.00, '2026-12-30', 'In Progress', '2026-11-08 10:15:00'),

(4, 4, 4, 'AI Project', 'Clinical Referral Letter Entity Extractor',
 'Extract structured patient symptoms, medication mentions, and urgency flags from anonymized referral letters.',
 1700.00, '2027-01-25', 'Open', '2026-11-22 13:20:00'),

(5, 5, 8, 'Service Request', 'Multi-Store Seasonal Demand Forecast',
 'Produce weekly SKU-level demand forecasts for 12 retail locations using two years of POS transaction history.',
 1250.00, '2027-01-30', 'Open', '2026-12-01 11:00:00'),

(6, 3, 7, 'AI Project', 'Financial QA Model Fine-Tuning',
 'Fine-tune an 8B open-weight model on curated financial analyst Q&A pairs and benchmark hallucination rates.',
 3200.00, '2027-02-15', 'Open', '2026-12-04 16:40:00'),

(7, 5, 2, 'AI Project', 'Boutique Product Recommendation Prototype',
 'Draft scoping project for next quarter cross-sell recommendations.',
 1900.00, '2027-03-01', 'Draft', '2026-12-06 10:00:00');

-- Add realistic status transitions to project_status_history (note: insert trigger already added initial rows)
INSERT INTO project_status_history (project_id, old_status, new_status, changed_at) VALUES
(1, 'Open', 'In Progress', '2026-09-14 11:00:00'),
(1, 'In Progress', 'Completed', '2026-10-20 17:30:00'),
(2, 'Open', 'In Progress', '2026-10-08 10:00:00'),
(2, 'In Progress', 'Completed', '2026-11-18 15:45:00'),
(3, 'Open', 'In Progress', '2026-11-14 09:20:00');

-- Project Requirements
INSERT INTO project_requirements (project_id, requirement_order, requirement_text, priority) VALUES
(1, 1, 'Achieve ROC-AUC >= 0.84 on out-of-time validation split.', 'Must Have'),
(1, 2, 'Provide feature importance / SHAP explanations for top 10 predictors.', 'Must Have'),
(1, 3, 'Package inference function as a reproducible Python module.', 'Should Have'),
(2, 1, 'Process 1080p frames under 60ms per image on single GPU.', 'Must Have'),
(2, 2, 'Export model weights in ONNX format with confusion matrix report.', 'Must Have'),
(3, 1, 'Index 400+ PDF documents with page-level citation metadata.', 'Must Have'),
(3, 2, 'Include an evaluation script measuring groundedness on 50 test questions.', 'Must Have'),
(3, 3, 'Provide Docker Compose configuration for local deployment.', 'Nice to Have'),
(4, 1, 'Extract medication names, dosages, and referral urgency with F1 >= 0.88.', 'Must Have'),
(4, 2, 'Return structured JSON output matching provided schema.', 'Must Have'),
(5, 1, 'Forecast 8 weeks ahead per store and category with prediction intervals.', 'Must Have'),
(5, 2, 'Compare baseline seasonal naive vs gradient boosted / Prophet models.', 'Should Have'),
(6, 1, 'Train LoRA adapter on provided 3,000 Q&A pairs.', 'Must Have'),
(6, 2, 'Report Rouge-L and factual accuracy before and after fine-tuning.', 'Must Have'),
(7, 1, 'Generate top-5 item recommendations per customer session.', 'Must Have');

-- Project Required Skills
INSERT INTO project_skills (project_id, skill_id) VALUES
(1, 1), (1, 2), (1, 9),
(2, 1), (2, 3), (2, 6),
(3, 1), (3, 7), (3, 11),
(4, 1), (4, 5), (4, 12),
(5, 1), (5, 9), (5, 10),
(6, 1), (6, 5), (6, 8),
(7, 1), (7, 2);

-- ----------------------------------------------------------------------------
-- 7. Proposals
-- ----------------------------------------------------------------------------
INSERT INTO proposals (id, project_id, freelancer_id, cover_letter, quoted_amount, delivery_days, status, submitted_at) VALUES
(1, 1, 6, 'I have built credit risk and delinquency models for two UK fintechs using calibrated XGBoost and SHAP reporting.', 1500.00, 28, 'Accepted', '2026-09-11 10:15:00'),
(2, 1, 9, 'I can deliver a clean gradient-boosted baseline and SQL feature extraction pipeline within four weeks.', 1450.00, 30, 'Rejected', '2026-09-12 14:00:00'),
(3, 2, 7, 'Experienced in industrial visual inspection using YOLOv8 and ONNX Runtime under tight latency budgets.', 2400.00, 32, 'Accepted', '2026-10-05 16:20:00'),
(4, 3, 6, 'I specialize in citation-grounded RAG architectures with automated hallucination evaluation suites.', 2700.00, 35, 'Accepted', '2026-11-10 09:50:00'),
(5, 3, 8, 'Happy to build a hybrid dense + BM25 retrieval pipeline over your compliance PDFs.', 2600.00, 38, 'Rejected', '2026-11-11 12:10:00'),
(6, 4, 8, 'I have deployed SpaCy + BioBERT clinical NER pipelines with strict JSON schema validation.', 1650.00, 24, 'Pending', '2026-11-24 11:00:00'),
(7, 4, 6, 'Can deliver a fine-tuned transformer extraction pipeline with FastAPI wrapper.', 1700.00, 26, 'Pending', '2026-11-25 15:40:00'),
(8, 5, 9, 'I can build hierarchical SKU demand forecasts with Prophet and LightGBM benchmarks.', 1200.00, 20, 'Pending', '2026-12-02 10:30:00'),
(9, 6, 8, 'Withdrawn due to schedule conflict on another enterprise NLP project.', 3100.00, 40, 'Withdrawn', '2026-12-05 09:00:00');

-- ----------------------------------------------------------------------------
-- 8. Assignments
-- ----------------------------------------------------------------------------
INSERT INTO assignments (id, project_id, proposal_id, client_id, freelancer_id, agreed_amount, assigned_at, completed_at) VALUES
(1, 1, 1, 3, 6, 1500.00, '2026-09-14 11:00:00', '2026-10-20 17:30:00'),
(2, 2, 3, 4, 7, 2400.00, '2026-10-08 10:00:00', '2026-11-18 15:45:00'),
(3, 3, 4, 3, 6, 2700.00, '2026-11-14 09:20:00', NULL);

-- ----------------------------------------------------------------------------
-- 9. Project Progress Updates
-- ----------------------------------------------------------------------------
INSERT INTO project_progress_updates (assignment_id, freelancer_id, title, update_text, completion_percent, created_at) VALUES
(1, 6, 'Data Audit & Feature Pipeline Complete', 'Completed missing-value diagnostics and temporal train/test split; baseline AUC is 0.81.', 45, '2026-09-25 16:00:00'),
(1, 6, 'Final Calibrated XGBoost + SHAP Delivery', 'Achieved 0.86 ROC-AUC on out-of-time validation and packaged SHAP explainability notebook.', 100, '2026-10-19 14:30:00'),
(2, 7, 'Dataset Labeling & Augmentation', 'Standardized 4,200 vial images and trained initial YOLOv8 detector.', 50, '2026-10-24 11:15:00'),
(2, 7, 'ONNX Export & Latency Benchmark', 'Exported FP16 ONNX model achieving 34ms average inference per frame with 97.4% mAP.', 100, '2026-11-17 17:00:00'),
(3, 6, 'PDF Chunking & Vector Index Setup', 'Ingested 412 compliance documents with page-level metadata and hybrid retrieval.', 40, '2026-11-26 15:10:00'),
(3, 6, 'Citation Guardrails & Evaluation Suite', 'Implemented strict citation verification; currently running 50-question groundedness benchmark.', 70, '2026-12-03 18:05:00');

-- ----------------------------------------------------------------------------
-- 10. Payments (historical commission rate 8.00% on older Sept/Oct payments, 10.00% on Nov/Dec)
-- ----------------------------------------------------------------------------
INSERT INTO payments (id, assignment_id, client_id, freelancer_id, amount, commission_rate, commission_amount, reference_number, payment_note, status, paid_at, created_at) VALUES
(1, 1, 3, 6, 750.00, 8.00, 60.00, 'PAY-2026-0001', 'Milestone 1 deposit (50%)', 'Paid', '2026-09-16 12:00:00', '2026-09-15 10:00:00'),
(2, 1, 3, 6, 750.00, 8.00, 60.00, 'PAY-2026-0002', 'Final delivery settlement', 'Paid', '2026-10-21 10:30:00', '2026-10-20 18:00:00'),
(3, 2, 4, 7, 1200.00, 8.00, 96.00, 'PAY-2026-0003', 'Initial milestone payment', 'Paid', '2026-10-12 09:45:00', '2026-10-10 14:00:00'),
(4, 2, 4, 7, 1200.00, 10.00, 120.00, 'PAY-2026-0004', 'Final ONNX delivery payment', 'Paid', '2026-11-19 11:20:00', '2026-11-18 16:00:00'),
(5, 3, 3, 6, 1350.00, 10.00, 135.00, 'PAY-2026-0005', 'Phase 1 RAG ingestion milestone', 'Paid', '2026-11-28 14:00:00', '2026-11-27 09:30:00'),
(6, 3, 3, 6, 650.00, 10.00, 65.00, 'PAY-2026-0006', 'Phase 2 benchmark milestone (awaiting sign-off)', 'Pending', NULL, '2026-12-04 10:00:00'),
(7, 3, 3, 6, 300.00, 10.00, 30.00, 'PAY-2026-0007', 'Superseded duplicate invoice reference', 'Failed', NULL, '2026-11-26 16:00:00');

-- ----------------------------------------------------------------------------
-- 11. Reviews (mutual reviews on Completed assignments 1 and 2)
-- ----------------------------------------------------------------------------
INSERT INTO reviews (assignment_id, reviewer_id, reviewee_id, rating, comment, created_at) VALUES
(1, 3, 6, 5, 'Outstanding model calibration and clear SHAP documentation. Delivered ahead of deadline.', '2026-10-22 10:00:00'),
(1, 6, 3, 5, 'Well-scoped requirements, clean dataset schema, and prompt feedback throughout.', '2026-10-22 14:15:00'),
(2, 4, 7, 5, 'Exceeded our latency target and provided thorough confusion matrix diagnostics.', '2026-11-20 09:30:00'),
(2, 7, 4, 4, 'Great technical collaboration; sample image batch took two extra days to arrive.', '2026-11-20 12:40:00');

-- ----------------------------------------------------------------------------
-- 12. Disputes
-- ----------------------------------------------------------------------------
INSERT INTO disputes (id, project_id, assignment_id, raised_by_user_id, subject, description, status, resolution_notes, resolved_by_admin_id, created_at, resolved_at) VALUES
(1, 2, 2, 4, 'Clarification on extra camera angle edge cases',
 'Client requested clarification whether low-light glare frames were covered in the original defect taxonomy.',
 'Resolved', 'Reviewed scope requirements; freelancer added 200 augmented glare samples and client signed off.', 1, '2026-11-10 11:00:00', '2026-11-13 16:00:00'),
(2, 3, 3, 6, 'Delay in receiving 40 remaining compliance PDFs',
 'Freelancer flagged that 40 policy appendices are still pending upload, which may impact final evaluation date.',
 'Under Review', 'Admin contacted FinSight compliance team to confirm upload schedule.', NULL, '2026-12-03 10:30:00', NULL);

-- Additional fictional coursework scenarios
START TRANSACTION;
INSERT INTO ai_services (id, category_id, name, description, base_price) VALUES
(10, 3, 'Document Search Evaluation', 'Assess retrieval relevance for a document collection.', 1200);

INSERT INTO users (id, email, password_hash, full_name, role, account_status) VALUES
(10, 'client4@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Maya Silva', 'client', 'Active'),
(17, 'freelancer5@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Asha Raman', 'freelancer', 'Active'),
(11, 'client5@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Noah Dias', 'client', 'Active'),
(18, 'freelancer6@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Dylan Gomes', 'freelancer', 'Active'),
(12, 'client6@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Lina Fernando', 'client', 'Active'),
(19, 'freelancer7@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Meera Patel', 'freelancer', 'Active'),
(13, 'client7@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Ravi Jayasuriya', 'client', 'Active'),
(20, 'freelancer8@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Eli Silva', 'freelancer', 'Active'),
(14, 'client8@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Hana Perera', 'client', 'Active'),
(21, 'freelancer9@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Amal Deen', 'freelancer', 'Active'),
(15, 'client9@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Samira Deen', 'client', 'Active'),
(22, 'freelancer10@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Nila Rao', 'freelancer', 'Active'),
(16, 'client10@ainexus.local', 'DEMO_SETUP_REQUIRED', 'Owen Senanayake', 'client', 'Active');

INSERT INTO client_profiles (user_id, client_type, organization_name, industry) VALUES
(10, 'Organization', 'Invoice field extraction Studio', 'Technology'),
(11, 'Organization', 'Retail demand forecast Studio', 'Technology'),
(12, 'Organization', 'Support ticket routing Studio', 'Technology'),
(13, 'Organization', 'Packaging defect detection Studio', 'Technology'),
(14, 'Organization', 'Knowledge base search Studio', 'Technology'),
(15, 'Organization', 'Delivery estimate model Studio', 'Technology'),
(16, 'Organization', 'Survey feedback analysis Studio', 'Technology');

INSERT INTO freelancer_profiles (user_id, headline, bio, hourly_rate) VALUES
(17, 'Invoice field extraction', 'Extract supplier, subtotal and tax fields from sample invoices.', 150),
(18, 'Retail demand forecast', 'Forecast weekly sales for three product categories.', 160),
(19, 'Support ticket routing', 'Route customer messages into four support queues.', 170),
(20, 'Packaging defect detection', 'Flag torn labels and missing seals in product images.', 180),
(21, 'Knowledge base search', 'Return relevant passages from equipment manuals.', 190),
(22, 'Delivery estimate model', 'Estimate arrival times using route and depot history.', 200);

INSERT INTO freelancer_skills (freelancer_id, skill_id, proficiency_level) VALUES
(17, 1, 'Advanced'),
(18, 2, 'Advanced'),
(19, 3, 'Advanced'),
(20, 4, 'Advanced'),
(21, 5, 'Advanced'),
(22, 6, 'Advanced');

INSERT INTO freelancer_services (freelancer_id, service_id, custom_rate) VALUES
(17, 10, 1200),
(18, 10, 1300),
(19, 10, 1400),
(20, 10, 1500),
(21, 10, 1600),
(22, 10, 1700);

INSERT INTO projects (id, client_id, service_id, listing_type, title, description, budget, deadline, status, created_at) VALUES
(8, 10, 10, 'AI Project', 'Invoice field extraction', 'Extract supplier, subtotal and tax fields from sample invoices.', 1500, '2026-12-09', 'Completed', '2026-11-01 09:00:00'),
(9, 11, 10, 'AI Project', 'Retail demand forecast', 'Forecast weekly sales for three product categories.', 1500, '2026-12-09', 'Completed', '2026-11-01 09:00:00'),
(10, 12, 10, 'AI Project', 'Support ticket routing', 'Route customer messages into four support queues.', 1500, '2026-12-09', 'Completed', '2026-11-01 09:00:00'),
(11, 13, 10, 'AI Project', 'Packaging defect detection', 'Flag torn labels and missing seals in product images.', 1500, '2026-12-09', 'Completed', '2026-11-01 09:00:00'),
(12, 14, 10, 'AI Project', 'Knowledge base search', 'Return relevant passages from equipment manuals.', 1500, '2026-12-09', 'Completed', '2026-11-01 09:00:00'),
(13, 15, 10, 'AI Project', 'Delivery estimate model', 'Estimate arrival times using route and depot history.', 1500, '2026-12-09', 'Completed', '2026-11-01 09:00:00'),
(14, 16, 10, 'AI Project', 'Survey feedback analysis', 'Summarize recurring complaints from survey text.', 1500, '2026-12-09', 'Completed', '2026-11-01 09:00:00');

INSERT INTO project_requirements (project_id, requirement_order, requirement_text, priority) VALUES
(8, 1, 'Extract supplier, subtotal and tax fields from sample invoices.', 'Must Have'),
(9, 1, 'Forecast weekly sales for three product categories.', 'Must Have'),
(10, 1, 'Route customer messages into four support queues.', 'Must Have'),
(11, 1, 'Flag torn labels and missing seals in product images.', 'Must Have'),
(12, 1, 'Return relevant passages from equipment manuals.', 'Must Have'),
(13, 1, 'Estimate arrival times using route and depot history.', 'Must Have'),
(14, 1, 'Summarize recurring complaints from survey text.', 'Must Have');

INSERT INTO project_skills (project_id, skill_id) VALUES
(8, 1),
(9, 2),
(10, 3),
(11, 4),
(12, 5),
(13, 6),
(14, 1);

INSERT INTO proposals (id, project_id, freelancer_id, cover_letter, quoted_amount, delivery_days, status, submitted_at) VALUES
(10, 8, 17, 'Deliver a measured baseline and a documented evaluation.', 1200, 14, 'Accepted', '2026-11-02 09:00:00'),
(11, 9, 18, 'Deliver a measured baseline and a documented evaluation.', 1200, 14, 'Accepted', '2026-11-02 09:00:00'),
(12, 10, 19, 'Deliver a measured baseline and a documented evaluation.', 1200, 14, 'Accepted', '2026-11-02 09:00:00'),
(13, 11, 20, 'Deliver a measured baseline and a documented evaluation.', 1200, 14, 'Accepted', '2026-11-02 09:00:00'),
(14, 12, 21, 'Deliver a measured baseline and a documented evaluation.', 1200, 14, 'Accepted', '2026-11-02 09:00:00'),
(15, 13, 22, 'Deliver a measured baseline and a documented evaluation.', 1200, 14, 'Accepted', '2026-11-02 09:00:00'),
(16, 14, 17, 'Deliver a measured baseline and a documented evaluation.', 1200, 14, 'Accepted', '2026-11-02 09:00:00');

INSERT INTO assignments (id, project_id, proposal_id, client_id, freelancer_id, agreed_amount, assigned_at, completed_at) VALUES
(4, 8, 10, 10, 17, 1200, '2026-11-03 09:00:00', '2026-11-18 09:00:00'),
(5, 9, 11, 11, 18, 1200, '2026-11-03 09:00:00', '2026-11-18 09:00:00'),
(6, 10, 12, 12, 19, 1200, '2026-11-03 09:00:00', '2026-11-18 09:00:00'),
(7, 11, 13, 13, 20, 1200, '2026-11-03 09:00:00', '2026-11-18 09:00:00'),
(8, 12, 14, 14, 21, 1200, '2026-11-03 09:00:00', '2026-11-18 09:00:00'),
(9, 13, 15, 15, 22, 1200, '2026-11-03 09:00:00', '2026-11-18 09:00:00'),
(10, 14, 16, 16, 17, 1200, '2026-11-03 09:00:00', '2026-11-18 09:00:00');

INSERT INTO project_progress_updates (assignment_id, freelancer_id, title, update_text, completion_percent, created_at) VALUES
(4, 17, 'Evaluation delivered', 'Extract supplier, subtotal and tax fields from sample invoices.', 100, '2026-11-17 09:00:00'),
(5, 18, 'Evaluation delivered', 'Forecast weekly sales for three product categories.', 100, '2026-11-17 09:00:00'),
(6, 19, 'Evaluation delivered', 'Route customer messages into four support queues.', 100, '2026-11-17 09:00:00'),
(7, 20, 'Evaluation delivered', 'Flag torn labels and missing seals in product images.', 100, '2026-11-17 09:00:00'),
(8, 21, 'Evaluation delivered', 'Return relevant passages from equipment manuals.', 100, '2026-11-17 09:00:00'),
(9, 22, 'Evaluation delivered', 'Estimate arrival times using route and depot history.', 100, '2026-11-17 09:00:00'),
(10, 17, 'Evaluation delivered', 'Summarize recurring complaints from survey text.', 100, '2026-11-17 09:00:00');

INSERT INTO payments (id, assignment_id, client_id, freelancer_id, amount, commission_rate, commission_amount, reference_number, payment_note, status, paid_at, created_at) VALUES
(8, 4, 10, 17, 1200, 10, 120, 'PAY-COURSEWORK-1', 'Final evaluation settlement', 'Paid', '2026-11-19 09:00:00', '2026-11-19 08:00:00'),
(9, 5, 11, 18, 1200, 10, 120, 'PAY-COURSEWORK-2', 'Final evaluation settlement', 'Paid', '2026-11-19 09:00:00', '2026-11-19 08:00:00'),
(10, 6, 12, 19, 1200, 10, 120, 'PAY-COURSEWORK-3', 'Final evaluation settlement', 'Paid', '2026-11-19 09:00:00', '2026-11-19 08:00:00'),
(11, 7, 13, 20, 1200, 10, 120, 'PAY-COURSEWORK-4', 'Final evaluation settlement', 'Paid', '2026-11-19 09:00:00', '2026-11-19 08:00:00'),
(12, 8, 14, 21, 1200, 10, 120, 'PAY-COURSEWORK-5', 'Final evaluation settlement', 'Paid', '2026-11-19 09:00:00', '2026-11-19 08:00:00'),
(13, 9, 15, 22, 1200, 10, 120, 'PAY-COURSEWORK-6', 'Final evaluation settlement', 'Paid', '2026-11-19 09:00:00', '2026-11-19 08:00:00'),
(14, 10, 16, 17, 1200, 10, 120, 'PAY-COURSEWORK-7', 'Final evaluation settlement', 'Paid', '2026-11-19 09:00:00', '2026-11-19 08:00:00');

INSERT INTO reviews (assignment_id, reviewer_id, reviewee_id, rating, comment, created_at) VALUES
(4, 10, 17, 4, 'Delivery included reproducible evaluation results.', '2026-11-20 09:00:00'),
(4, 17, 10, 4, 'Project scope and validation criteria were clear.', '2026-11-20 09:00:00'),
(5, 11, 18, 5, 'Delivery included reproducible evaluation results.', '2026-11-20 09:00:00'),
(5, 18, 11, 5, 'Project scope and validation criteria were clear.', '2026-11-20 09:00:00'),
(6, 12, 19, 4, 'Delivery included reproducible evaluation results.', '2026-11-20 09:00:00'),
(6, 19, 12, 4, 'Project scope and validation criteria were clear.', '2026-11-20 09:00:00'),
(7, 13, 20, 5, 'Delivery included reproducible evaluation results.', '2026-11-20 09:00:00'),
(7, 20, 13, 5, 'Project scope and validation criteria were clear.', '2026-11-20 09:00:00'),
(8, 14, 21, 4, 'Delivery included reproducible evaluation results.', '2026-11-20 09:00:00'),
(8, 21, 14, 4, 'Project scope and validation criteria were clear.', '2026-11-20 09:00:00'),
(9, 15, 22, 5, 'Delivery included reproducible evaluation results.', '2026-11-20 09:00:00'),
(9, 22, 15, 5, 'Project scope and validation criteria were clear.', '2026-11-20 09:00:00'),
(10, 16, 17, 4, 'Delivery included reproducible evaluation results.', '2026-11-20 09:00:00'),
(10, 17, 16, 4, 'Project scope and validation criteria were clear.', '2026-11-20 09:00:00');

INSERT INTO disputes (id, project_id, assignment_id, raised_by_user_id, subject, description, status, resolution_notes, resolved_by_admin_id, created_at, resolved_at) VALUES
(3, 8, 4, 10, 'Scope clarification: Invoice field extraction', 'Clarify which evaluation examples are in scope.', 'Resolved', 'Both parties agreed on the evaluation examples.', 1, '2026-11-05 09:00:00', '2026-11-06 09:00:00'),
(4, 9, 5, 11, 'Scope clarification: Retail demand forecast', 'Clarify which evaluation examples are in scope.', 'Resolved', 'Both parties agreed on the evaluation examples.', 1, '2026-11-05 09:00:00', '2026-11-06 09:00:00'),
(5, 10, 6, 12, 'Scope clarification: Support ticket routing', 'Clarify which evaluation examples are in scope.', 'Resolved', 'Both parties agreed on the evaluation examples.', 1, '2026-11-05 09:00:00', '2026-11-06 09:00:00'),
(6, 11, 7, 13, 'Scope clarification: Packaging defect detection', 'Clarify which evaluation examples are in scope.', 'Resolved', 'Both parties agreed on the evaluation examples.', 1, '2026-11-05 09:00:00', '2026-11-06 09:00:00'),
(7, 12, 8, 14, 'Scope clarification: Knowledge base search', 'Clarify which evaluation examples are in scope.', 'Resolved', 'Both parties agreed on the evaluation examples.', 1, '2026-11-05 09:00:00', '2026-11-06 09:00:00'),
(8, 13, 9, 15, 'Scope clarification: Delivery estimate model', 'Clarify which evaluation examples are in scope.', 'Resolved', 'Both parties agreed on the evaluation examples.', 1, '2026-11-05 09:00:00', '2026-11-06 09:00:00'),
(9, 14, 10, 16, 'Scope clarification: Survey feedback analysis', 'Clarify which evaluation examples are in scope.', 'Resolved', 'Both parties agreed on the evaluation examples.', 1, '2026-11-05 09:00:00', '2026-11-06 09:00:00'),
(10, 6, NULL, 3, 'Clarify training data license', 'Client requested confirmation of the permitted training dataset.', 'Open', NULL, NULL, '2026-12-07 09:00:00', NULL);

COMMIT;
