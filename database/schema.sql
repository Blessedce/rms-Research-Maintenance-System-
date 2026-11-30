-- phpMyAdmin SQL Dump
-- version 5.2.1deb3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Oct 21, 2026 at 11:12 AM
-- Server version: 8.0.46-0ubuntu0.24.04.4
-- PHP Version: 8.3.6
--
-- SCHEMA-ONLY: table structures, indexes, AUTO_INCREMENT and foreign keys,
-- plus reference data for `roles` and `schools`. No user/personal data.

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `journal_platform`
--

-- --------------------------------------------------------

--
-- Table structure for table `articles`
--

CREATE TABLE `articles` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `journal` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `article` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `school_id` int DEFAULT NULL,
  `ISSN_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `publication_date` date DEFAULT NULL,
  `doi` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `citation_count` int DEFAULT '0',
  `status` enum('draft','submitted','under_review','published','rejected') COLLATE utf8mb4_unicode_ci DEFAULT 'published',
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `audit_logs`
--

CREATE TABLE `audit_logs` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `action` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `table_name` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `record_id` int DEFAULT NULL,
  `old_values` text COLLATE utf8mb4_unicode_ci,
  `new_values` text COLLATE utf8mb4_unicode_ci,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `books`
--

CREATE TABLE `books` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `publisher` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `isbn` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `publication_date` date NOT NULL,
  `status` enum('draft','published','in_press') COLLATE utf8mb4_unicode_ci DEFAULT 'published',
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `book_chapters`
--

CREATE TABLE `book_chapters` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `book_id` int DEFAULT NULL,
  `chapter_title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `chapter_number` int NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `publication_date` date NOT NULL,
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clearance_application_counter`
--

CREATE TABLE `clearance_application_counter` (
  `id` int NOT NULL,
  `year` int NOT NULL,
  `counter` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clearance_notifications`
--

CREATE TABLE `clearance_notifications` (
  `id` int NOT NULL,
  `clearance_id` int NOT NULL,
  `recipient_id` int NOT NULL,
  `notification_type` enum('submitted','supervisor_review_requested','supervisor_approved','supervisor_rejected','ethics_review_started','approved','rejected','revision_required','reminder') COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci,
  `is_read` tinyint(1) DEFAULT '0',
  `sent_via` enum('email','sms','system') COLLATE utf8mb4_unicode_ci DEFAULT 'system',
  `sent_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `read_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `clearance_review_history`
--

CREATE TABLE `clearance_review_history` (
  `id` int NOT NULL,
  `clearance_id` int NOT NULL,
  `reviewer_id` int NOT NULL,
  `action` enum('submitted','supervisor_approved','supervisor_rejected','ethics_approved','ethics_rejected','revision_requested','resubmitted','withdrawn') COLLATE utf8mb4_unicode_ci NOT NULL,
  `comments` text COLLATE utf8mb4_unicode_ci,
  `previous_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `new_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `action_date` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `conferences`
--

CREATE TABLE `conferences` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `location` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `conference_type` enum('international','national','regional') COLLATE utf8mb4_unicode_ci DEFAULT 'national',
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ethical_clearances`
--

CREATE TABLE `ethical_clearances` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `user_type` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT 'student',
  `research_title` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `research_summary` text COLLATE utf8mb4_unicode_ci,
  `research_proposal_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `benefits_participants` text COLLATE utf8mb4_unicode_ci,
  `risks_participants` text COLLATE utf8mb4_unicode_ci,
  `benefits_community` text COLLATE utf8mb4_unicode_ci,
  `has_financial_support` tinyint(1) DEFAULT '0',
  `sponsor_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_institution_costs` tinyint(1) DEFAULT '0',
  `participant_costs` tinyint(1) DEFAULT '0',
  `budget_details` text COLLATE utf8mb4_unicode_ci,
  `student_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `programme` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supervisor_id` int DEFAULT NULL,
  `co_supervisor1_id` int DEFAULT NULL,
  `co_supervisor2_id` int DEFAULT NULL,
  `supervisor_approval_status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `supervisor_approval_date` datetime DEFAULT NULL,
  `supervisor_comments` text COLLATE utf8mb4_unicode_ci,
  `investigator_qualifications` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `investigator_address` text COLLATE utf8mb4_unicode_ci,
  `investigator_nationality` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_investigator_id` int DEFAULT NULL,
  `principal_investigator_id` int DEFAULT NULL,
  `status` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'submitted',
  `submission_date` datetime DEFAULT NULL,
  `ethics_review_date` datetime DEFAULT NULL,
  `approval_date` datetime DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `reviewer_id` int DEFAULT NULL,
  `reviewer_comments` text COLLATE utf8mb4_unicode_ci,
  `ethics_officer_signature` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `application_number` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `consent_form_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `questionnaire_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `additional_docs_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `budget_amount` decimal(15,2) DEFAULT NULL,
  `investigator_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `investigator_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `student_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `student_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supervisor_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supervisor_qualifications` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supervisor_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supervisor_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor1_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor1_qualifications` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor1_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor1_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor2_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor2_qualifications` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor2_phone` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_supervisor2_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `review_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT 'normal',
  `supervisor_status` enum('pending','approved','rejected','needs_revision') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `supervisor_reviewed_at` datetime DEFAULT NULL,
  `ethics_status` enum('pending','approved','rejected','needs_revision') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `ethics_comments` text COLLATE utf8mb4_unicode_ci,
  `ethics_reviewed_at` datetime DEFAULT NULL,
  `ethics_reviewed_by` int DEFAULT NULL,
  `proof_of_payment` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proof_of_payment_filename` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proof_of_payment_uploaded_at` datetime DEFAULT NULL,
  `research_attachment` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `research_attachment_filename` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `research_attachment_uploaded_at` datetime DEFAULT NULL,
  `investigator_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_investigator_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_investigator_qualifications` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_investigator_address` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_investigator_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `other_investigator_phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `principal_investigator_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `principal_investigator_qualifications` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `principal_investigator_address` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `principal_investigator_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `principal_investigator_phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_principal_investigator_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_principal_investigator_qualifications` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_principal_investigator_address` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_principal_investigator_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `co_principal_investigator_phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `rejection_reason` text COLLATE utf8mb4_unicode_ci
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `file_uploads`
--

CREATE TABLE `file_uploads` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `entity_type` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `entity_id` int NOT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `file_type` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `file_size` int DEFAULT NULL,
  `uploaded_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `grants`
--

CREATE TABLE `grants` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `grant_date` date NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `funding_agency` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('applied','awarded','ongoing','completed','rejected') COLLATE utf8mb4_unicode_ci DEFAULT 'awarded',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `type` enum('info','success','warning','error') COLLATE utf8mb4_unicode_ci DEFAULT 'info',
  `related_entity_type` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `related_entity_id` int DEFAULT NULL,
  `seen` tinyint(1) DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `patents`
--

CREATE TABLE `patents` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `application_number` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `filing_date` date NOT NULL,
  `grant_date` date DEFAULT NULL,
  `patent_office` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('filed','pending','granted','rejected','expired') COLLATE utf8mb4_unicode_ci DEFAULT 'filed',
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `research_projects`
--

CREATE TABLE `research_projects` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `title` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `start_date` date NOT NULL,
  `end_date` date DEFAULT NULL,
  `funding_amount` decimal(15,2) DEFAULT NULL,
  `status` enum('planning','ongoing','completed','suspended') COLLATE utf8mb4_unicode_ci DEFAULT 'ongoing',
  `progress_percentage` int DEFAULT '0',
  `file_path` varchar(500) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `ethical_clearance_id` int DEFAULT NULL,
  `clearance_required` tinyint(1) DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int NOT NULL,
  `name` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `description` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `level` int DEFAULT '1'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`, `description`, `created_at`, `level`) VALUES
(1, 'admin', 'System administrator with full access', '2025-11-04 07:49:12', 1),
(2, 'author', 'Researcher who can submit research outputs', '2025-11-04 07:49:12', 1),
(3, 'reviewer', 'Can review articles and submissions', '2025-11-04 07:49:12', 1),
(4, 'editor', 'Can edit and approve submissions', '2025-11-04 07:49:12', 1),
(5, 'student', 'Student Researcher', '2025-11-09 11:56:27', 1),
(6, 'lecturer', 'Academic staff / lecturer (synced from SIS)', '2026-10-21 10:24:36', 1);

-- --------------------------------------------------------

--
-- Table structure for table `schools`
--

CREATE TABLE `schools` (
  `id` int NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `code` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `schools`
--

INSERT INTO `schools` (`id`, `name`, `code`, `created_at`) VALUES
(1, 'School of Law', 'LAW', '2025-11-04 07:49:25'),
(2, 'School of Business', 'SOB', '2025-11-04 07:49:25'),
(3, 'School of Social Sciences', 'SSC', '2025-11-04 07:49:25'),
(4, 'School of Computing, Technology and Applied Sciences', 'SOCTAS', '2025-11-04 07:49:25');

-- --------------------------------------------------------

--
-- Table structure for table `submission_files`
--

CREATE TABLE `submission_files` (
  `id` int NOT NULL,
  `user_id` int NOT NULL,
  `submission_type` enum('article','conference','book','chapter','project','grant','patent') NOT NULL,
  `submission_id` int NOT NULL,
  `file_name` varchar(255) NOT NULL,
  `file_original_name` varchar(255) NOT NULL,
  `file_path` varchar(500) NOT NULL,
  `file_type` varchar(100) DEFAULT NULL,
  `file_size` int DEFAULT NULL,
  `uploaded_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `supervisor_assignments`
--

CREATE TABLE `supervisor_assignments` (
  `id` int NOT NULL,
  `student_id` int NOT NULL,
  `supervisor_id` int NOT NULL,
  `assignment_type` enum('primary','co-supervisor') COLLATE utf8mb4_unicode_ci DEFAULT 'primary',
  `assignment_date` date NOT NULL,
  `status` enum('active','completed','terminated') COLLATE utf8mb4_unicode_ci DEFAULT 'active',
  `notes` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `topic_approvals`
--

CREATE TABLE `topic_approvals` (
  `id` int NOT NULL,
  `application_number` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_id` int NOT NULL,
  `student_id` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `programme` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `proposed_title` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
  `research_area` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `background` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `objectives` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
    `conceptual_framework` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `supervisor_id` int DEFAULT NULL,
  `supervisor_name` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supervisor_email` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('submitted','approved','rejected','revision_required') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'submitted',
  `supervisor_comments` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `submission_date` datetime DEFAULT NULL,
  `decision_date` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `topic_approval_counter`
--

CREATE TABLE `topic_approval_counter` (
  `id` int NOT NULL,
  `year` int NOT NULL,
  `counter` int NOT NULL DEFAULT '0'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int NOT NULL,
  `username` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `full_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `phone` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `auth_source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'local',
  `external_role_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `external_role_name` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `external_status` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `external_school_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `last_identity_sync_at` timestamp NULL DEFAULT NULL,
  `email` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `external_user_id` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `school_id` int DEFAULT NULL,
  `status` enum('pending','active','inactive','suspended','rejected') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
  `email_verified` tinyint(1) DEFAULT '0',
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `user_type` enum('admin','lecturer','student') COLLATE utf8mb4_unicode_ci DEFAULT 'lecturer',
  `student_id` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `programme` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `qualifications` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `supervisor_id` int DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `user_roles`
--

CREATE TABLE `user_roles` (
  `user_id` int NOT NULL,
  `role_id` int NOT NULL,
  `assigned_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `articles`
--
ALTER TABLE `articles`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_school` (`school_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_pub_date` (`publication_date`);

--
-- Indexes for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_table` (`table_name`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indexes for table `books`
--
ALTER TABLE `books`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_pub_date` (`publication_date`);

--
-- Indexes for table `book_chapters`
--
ALTER TABLE `book_chapters`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_book` (`book_id`);

--
-- Indexes for table `clearance_application_counter`
--
ALTER TABLE `clearance_application_counter`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_year` (`year`);

--
-- Indexes for table `clearance_notifications`
--
ALTER TABLE `clearance_notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notification_recipient` (`recipient_id`,`is_read`),
  ADD KEY `idx_notification_clearance` (`clearance_id`);

--
-- Indexes for table `clearance_review_history`
--
ALTER TABLE `clearance_review_history`
  ADD PRIMARY KEY (`id`),
  ADD KEY `reviewer_id` (`reviewer_id`),
  ADD KEY `idx_review_clearance` (`clearance_id`),
  ADD KEY `idx_review_date` (`action_date`);

--
-- Indexes for table `conferences`
--
ALTER TABLE `conferences`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_date` (`date`);

--
-- Indexes for table `ethical_clearances`
--
ALTER TABLE `ethical_clearances`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `application_number` (`application_number`),
  ADD KEY `co_supervisor1_id` (`co_supervisor1_id`),
  ADD KEY `co_supervisor2_id` (`co_supervisor2_id`),
  ADD KEY `co_investigator_id` (`co_investigator_id`),
  ADD KEY `principal_investigator_id` (`principal_investigator_id`),
  ADD KEY `reviewer_id` (`reviewer_id`),
  ADD KEY `idx_clearance_status` (`status`),
  ADD KEY `idx_clearance_user` (`user_id`),
  ADD KEY `idx_clearance_supervisor` (`supervisor_id`);

--
-- Indexes for table `file_uploads`
--
ALTER TABLE `file_uploads`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_entity` (`entity_type`,`entity_id`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indexes for table `grants`
--
ALTER TABLE `grants`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user_seen` (`user_id`,`seen`),
  ADD KEY `idx_created` (`created_at`);

--
-- Indexes for table `patents`
--
ALTER TABLE `patents`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `application_number` (`application_number`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_app_number` (`application_number`);

--
-- Indexes for table `research_projects`
--
ALTER TABLE `research_projects`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `ethical_clearance_id` (`ethical_clearance_id`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `schools`
--
ALTER TABLE `schools`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`),
  ADD UNIQUE KEY `code` (`code`);

--
-- Indexes for table `submission_files`
--
ALTER TABLE `submission_files`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_submission` (`submission_type`,`submission_id`),
  ADD KEY `idx_user` (`user_id`);

--
-- Indexes for table `supervisor_assignments`
--
ALTER TABLE `supervisor_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_assignment` (`student_id`,`supervisor_id`,`assignment_type`),
  ADD KEY `idx_supervisor_assignments` (`supervisor_id`,`status`),
  ADD KEY `idx_student_assignments` (`student_id`,`status`);

--
-- Indexes for table `topic_approvals`
--
ALTER TABLE `topic_approvals`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `supervisor_id` (`supervisor_id`);

--
-- Indexes for table `topic_approval_counter`
--
ALTER TABLE `topic_approval_counter`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `year` (`year`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD UNIQUE KEY `email` (`email`),
  ADD UNIQUE KEY `ux_users_external_user_id` (`external_user_id`),
  ADD KEY `idx_email` (`email`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_school` (`school_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_user_type` (`user_type`),
  ADD KEY `idx_supervisor` (`supervisor_id`),
  ADD KEY `idx_student_id` (`student_id`);

--
-- Indexes for table `user_roles`
--
ALTER TABLE `user_roles`
  ADD PRIMARY KEY (`user_id`,`role_id`),
  ADD KEY `role_id` (`role_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `articles`
--
ALTER TABLE `articles`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `audit_logs`
--
ALTER TABLE `audit_logs`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `books`
--
ALTER TABLE `books`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `book_chapters`
--
ALTER TABLE `book_chapters`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clearance_application_counter`
--
ALTER TABLE `clearance_application_counter`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clearance_notifications`
--
ALTER TABLE `clearance_notifications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `clearance_review_history`
--
ALTER TABLE `clearance_review_history`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `conferences`
--
ALTER TABLE `conferences`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ethical_clearances`
--
ALTER TABLE `ethical_clearances`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `file_uploads`
--
ALTER TABLE `file_uploads`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `grants`
--
ALTER TABLE `grants`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `patents`
--
ALTER TABLE `patents`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `research_projects`
--
ALTER TABLE `research_projects`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `schools`
--
ALTER TABLE `schools`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `submission_files`
--
ALTER TABLE `submission_files`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `supervisor_assignments`
--
ALTER TABLE `supervisor_assignments`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `topic_approvals`
--
ALTER TABLE `topic_approvals`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `topic_approval_counter`
--
ALTER TABLE `topic_approval_counter`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `articles`
--
ALTER TABLE `articles`
  ADD CONSTRAINT `articles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `articles_ibfk_2` FOREIGN KEY (`school_id`) REFERENCES `schools` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `audit_logs`
--
ALTER TABLE `audit_logs`
  ADD CONSTRAINT `audit_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `books`
--
ALTER TABLE `books`
  ADD CONSTRAINT `books_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `book_chapters`
--
ALTER TABLE `book_chapters`
  ADD CONSTRAINT `book_chapters_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `book_chapters_ibfk_2` FOREIGN KEY (`book_id`) REFERENCES `books` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `clearance_notifications`
--
ALTER TABLE `clearance_notifications`
  ADD CONSTRAINT `clearance_notifications_ibfk_1` FOREIGN KEY (`clearance_id`) REFERENCES `ethical_clearances` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `clearance_notifications_ibfk_2` FOREIGN KEY (`recipient_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `clearance_review_history`
--
ALTER TABLE `clearance_review_history`
  ADD CONSTRAINT `clearance_review_history_ibfk_1` FOREIGN KEY (`clearance_id`) REFERENCES `ethical_clearances` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `clearance_review_history_ibfk_2` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `conferences`
--
ALTER TABLE `conferences`
  ADD CONSTRAINT `conferences_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `ethical_clearances`
--
ALTER TABLE `ethical_clearances`
  ADD CONSTRAINT `ethical_clearances_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `ethical_clearances_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `ethical_clearances_ibfk_3` FOREIGN KEY (`co_supervisor1_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `ethical_clearances_ibfk_4` FOREIGN KEY (`co_supervisor2_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `ethical_clearances_ibfk_5` FOREIGN KEY (`co_investigator_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `ethical_clearances_ibfk_6` FOREIGN KEY (`principal_investigator_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `ethical_clearances_ibfk_7` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `file_uploads`
--
ALTER TABLE `file_uploads`
  ADD CONSTRAINT `file_uploads_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `grants`
--
ALTER TABLE `grants`
  ADD CONSTRAINT `grants_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `patents`
--
ALTER TABLE `patents`
  ADD CONSTRAINT `patents_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `research_projects`
--
ALTER TABLE `research_projects`
  ADD CONSTRAINT `research_projects_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `research_projects_ibfk_2` FOREIGN KEY (`ethical_clearance_id`) REFERENCES `ethical_clearances` (`id`);

--
-- Constraints for table `submission_files`
--
ALTER TABLE `submission_files`
  ADD CONSTRAINT `submission_files_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `supervisor_assignments`
--
ALTER TABLE `supervisor_assignments`
  ADD CONSTRAINT `supervisor_assignments_ibfk_1` FOREIGN KEY (`student_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `supervisor_assignments_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `topic_approvals`
--
ALTER TABLE `topic_approvals`
  ADD CONSTRAINT `topic_approvals_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`),
  ADD CONSTRAINT `topic_approvals_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`school_id`) REFERENCES `schools` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `users_ibfk_2` FOREIGN KEY (`supervisor_id`) REFERENCES `users` (`id`);

--
-- Constraints for table `user_roles`
--
ALTER TABLE `user_roles`
  ADD CONSTRAINT `user_roles_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `user_roles_ibfk_2` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
