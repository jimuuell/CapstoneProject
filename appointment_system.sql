-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3307
-- Generation Time: Feb 18, 2026 at 01:43 PM
-- Server version: 10.4.28-MariaDB
-- PHP Version: 8.2.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `appointment_system`
--

-- --------------------------------------------------------

--
-- Table structure for table `admins`
--

CREATE TABLE `admins` (
  `admin_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `admins`
--

INSERT INTO `admins` (`admin_id`) VALUES
(1);

-- --------------------------------------------------------

--
-- Table structure for table `announcements`
--

CREATE TABLE `announcements` (
  `announcement_id` int(11) NOT NULL,
  `consultant_id` int(11) DEFAULT NULL,
  `subject` varchar(200) NOT NULL,
  `content` text NOT NULL,
  `expiration_date` date DEFAULT NULL,
  `status` enum('posted','draft','deleted') DEFAULT 'draft',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `show_consultant_name` tinyint(1) NOT NULL DEFAULT 1,
  `show_office_name` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `announcements`
--

INSERT INTO `announcements` (`announcement_id`, `consultant_id`, `subject`, `content`, `expiration_date`, `status`, `created_at`, `show_consultant_name`, `show_office_name`) VALUES
(1, 2, 'Registrar Advisory', 'Bring your student ID for document requests.', '2025-10-30', 'deleted', '2025-10-25 07:09:30', 1, 1),
(2, 2, 'May bagyo', 'Umuulan kaya walang pasok', '2025-11-14', 'deleted', '2025-11-07 15:05:55', 1, 1),
(3, 2, 'Tinatamad ang teacher', 'Wala muna pasok ngayon dahil tinatamad ang guro nyo, thankies', '2025-11-14', 'deleted', '2025-11-07 15:19:22', 1, 1),
(4, 2, 'Nag-tatae', 'Di ako makakapag trabaho dahil nag tatae ako', '2025-11-07', 'draft', '2025-11-07 15:36:30', 1, 1),
(5, 2, 'asd', 'asd', NULL, 'deleted', '2025-11-07 15:40:41', 1, 1),
(6, 2, 'asd', 'asd', NULL, 'draft', '2025-11-07 15:40:53', 1, 1),
(7, 2, 'asd1', 'as', NULL, 'deleted', '2025-11-07 15:58:15', 1, 1),
(8, 2, 'Important Update Regarding Document Processing and New Online Services', 'The Office of the Registrar Consultant is pleased to announce important updates designed to enhance service efficiency, effective October 15, 2025. We want to notify the public that due to a comprehensive system upgrade, the standard processing time for [Specific document, e.g., Transcript Requests or Certificate Reissuance] will be temporarily extended to [Y] business days. We expect to return to our standard processing schedule by [Date], and we strongly encourage everyone to submit requests well ahead of any firm deadlines. Simultaneously, we are launching the [Portal Name] online portal, which is now mandatory for submitting and tracking new requests for [List 1-2 key services]. Please register your account and complete all new submissions through [Website Link]. Should you have any questions or require assistance, please contact our support team at [Phone Number] or [Email Address] during our regular office hours.', '2025-11-14', 'posted', '2025-11-08 03:16:19', 1, 1),
(9, 2, 'Mandatory Annual Submission Deadline approaching for all Registered Entities', 'The Office of the Registrar Consultant reminds all registered individuals and entities that the mandatory annual compliance and update submission period is concluding soon. This annual requirement ensures the integrity and accuracy of the public registry, which is crucial for [State the purpose, e.g., legal standing, license renewal, or continuous service eligibility]. Please be advised that the final deadline for submitting your Annual Compliance Report and updated Designated Contact Information is [Date, e.g., December 31, 2025]. Submissions must be completed electronically via the official [Portal Name] located at [Website Link]. Failure to meet this deadline will result in your entity being classified as \"Non-Compliant,\" which may lead to [State consequence, e.g., late penalties, temporary suspension of services, or eventual administrative dissolution]. We strongly urge you to complete this essential process immediately to maintain your good standing. Should you encounter any difficulties, please refer to the detailed Submission Guide on our website, or contact our dedicated Compliance Support Desk at [Phone Number] or [Email Address].', '2025-11-14', 'posted', '2025-11-08 03:16:47', 1, 1),
(10, 2, 'Walang Pasok ang 4B', 'wala kayo pasok today\r\nwala kayo pasok today\r\nwala kayo pasok today\r\nwala kayo pasok today\r\nwala kayo pasok today\r\nwala kayo pasok today\r\nwala kayo pasok today\r\nwala kayo pasok today', '2026-01-23', 'deleted', '2026-01-21 15:16:45', 1, 1),
(11, 2, 'Walang Pasok ang 4A', 'WALANG PASOK ANG BSAIS', '2026-01-23', 'deleted', '2026-01-21 15:21:19', 1, 1),
(12, 2, 'PUBLIC ITO', 'PUBLIC ITO', '2026-01-23', 'posted', '2026-01-21 15:24:32', 1, 1),
(13, 2, 'Walang Pasok ang 4B', 'Walang Pasok 4B', '2026-01-22', 'posted', '2026-01-21 15:30:03', 1, 1),
(14, 2, 'Walang Pasok 4A', '4A wala kayo pasok', NULL, 'posted', '2026-01-21 15:30:17', 1, 1),
(15, 2, 'Pareho kayo wala pasok', 'Pareho kayo wala pasok', '2026-01-22', 'posted', '2026-01-21 15:31:35', 1, 1),
(16, 2, 'ANNOUNCEMENT ITO', 'NA PARA SAYO LANG', NULL, 'posted', '2026-01-22 04:04:30', 1, 1),
(17, 2, 'ANNOUNCEMENT NO. 1 NO NAME', 'WALA DAPAT PANGALAN TO', NULL, 'posted', '2026-01-22 04:05:32', 0, 0),
(21, NULL, 'rew', 'rew', NULL, 'posted', '2026-02-12 15:15:52', 0, 0);

-- --------------------------------------------------------

--
-- Table structure for table `announcement_targets`
--

CREATE TABLE `announcement_targets` (
  `id` int(11) NOT NULL,
  `announcement_id` int(11) NOT NULL,
  `is_public` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = Public to all, 0 = Targeted',
  `year_level` varchar(20) DEFAULT NULL,
  `course` varchar(100) DEFAULT NULL,
  `section` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `announcement_targets`
--

INSERT INTO `announcement_targets` (`id`, `announcement_id`, `is_public`, `year_level`, `course`, `section`, `created_at`) VALUES
(1, 10, 0, '4', 'BSIS', 'B', '2026-01-21 15:16:45'),
(2, 11, 0, '4', 'BSIS', 'B', '2026-01-21 15:21:19'),
(3, 12, 1, NULL, NULL, NULL, '2026-01-21 15:24:32'),
(4, 13, 0, '4', 'BSIS', 'B', '2026-01-21 15:30:03'),
(5, 14, 0, '4', 'BSAIS', 'A', '2026-01-21 15:30:17'),
(6, 15, 0, '4', 'BSAIS', 'A', '2026-01-21 15:31:35'),
(7, 15, 0, '4', 'BSIS', 'B', '2026-01-21 15:31:35'),
(8, 16, 0, '4', 'BSIS', 'B', '2026-01-22 04:04:30'),
(9, 17, 1, NULL, NULL, NULL, '2026-01-22 04:05:32'),
(10, 21, 1, NULL, NULL, NULL, '2026-02-12 15:15:52');

-- --------------------------------------------------------

--
-- Table structure for table `appointments`
--

CREATE TABLE `appointments` (
  `appointment_id` int(11) NOT NULL,
  `availability_id` int(11) NOT NULL,
  `consultee_id` int(11) NOT NULL,
  `offer_id` int(11) DEFAULT NULL,
  `custom_service_name` varchar(255) DEFAULT NULL,
  `queue_number` int(11) DEFAULT NULL,
  `status` enum('approved','done','cancelled','expired') NOT NULL DEFAULT 'approved',
  `reason_for_cancellation` text DEFAULT NULL,
  `feedback` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `appointments`
--

INSERT INTO `appointments` (`appointment_id`, `availability_id`, `consultee_id`, `offer_id`, `custom_service_name`, `queue_number`, `status`, `reason_for_cancellation`, `feedback`, `created_at`) VALUES
(1, 2, 9, 4, NULL, 3, 'expired', NULL, NULL, '2025-11-02 09:53:01'),
(2, 1, 9, 2, NULL, 4, 'expired', NULL, NULL, '2025-11-02 09:57:28'),
(3, 2, 9, 4, NULL, 4, 'expired', NULL, NULL, '2025-11-02 10:01:32'),
(4, 24, 9, 1, NULL, 1, 'cancelled', 'asd', NULL, '2025-11-02 14:21:02'),
(5, 1, 9, 2, NULL, 3, 'done', NULL, 'Naging malinaw ang pag-explain sa proseso ng clearance.', '2025-10-28 01:00:00'),
(6, 3, 9, 4, NULL, 3, 'cancelled', 'Nagkaroon ng biglaang class conflict sa schedule.', NULL, '2025-10-31 03:00:00'),
(7, 1, 9, 1, NULL, 1, 'done', NULL, 'Nakuha ko na po yung request kong Good Moral cert. Mabilis ang proseso.', '2025-10-25 06:30:15'),
(8, 2, 9, 3, NULL, 1, 'cancelled', 'Na-resolve ko na po yung issue sa student portal ko, hindi na kailangan ng tech support.', NULL, '2025-10-26 02:05:00'),
(9, 3, 9, 4, NULL, 1, 'done', NULL, 'Na-assist ako nang maayos para sa ID replacement. Salamat po.', '2025-10-27 07:00:00'),
(10, 1, 9, 2, NULL, 2, 'cancelled', 'Biglaang nagkasakit, hindi makakapunta sa school para sa face-to-face signing.', NULL, '2025-10-28 00:15:10'),
(11, 2, 9, 3, NULL, 2, 'done', NULL, 'Naayos na po yung login credentials ko. Very helpful si Sir John.', '2025-10-29 03:30:00'),
(12, 3, 9, 1, NULL, 2, 'cancelled', 'Nagkamali po ng pag-book, in-cancel ko para mag-book sa tamang schedule.', NULL, '2025-10-30 01:00:00'),
(13, 2, 9, 4, NULL, 5, 'expired', NULL, NULL, '2025-11-04 10:10:16'),
(14, 2, 11, 4, NULL, 6, 'expired', NULL, NULL, '2025-11-04 13:37:16'),
(28, 5, 7, NULL, 'chika', 1, 'cancelled', '', NULL, '2025-11-06 14:59:02'),
(29, 11, 7, 2, NULL, 1, 'cancelled', '', NULL, '2025-11-07 05:46:29'),
(30, 16, 7, 1, NULL, 1, 'cancelled', '', NULL, '2025-11-07 05:53:17'),
(31, 20, 7, NULL, 'Chika Session', 1, 'done', NULL, 'Wala lang', '2025-11-07 05:54:44'),
(37, 22, 7, 1, NULL, 1, 'done', NULL, NULL, '2025-11-07 14:26:07'),
(38, 22, 9, 2, NULL, 2, 'expired', NULL, NULL, '2025-11-07 14:28:25'),
(41, 20, 9, NULL, 'Mag aapply sa Dean\'s List', 2, 'done', NULL, NULL, '2025-11-08 05:49:30'),
(42, 23, 9, NULL, 'Magpapaconsult', 1, 'cancelled', 'a', NULL, '2025-11-08 05:53:18'),
(43, 6, 9, 2, NULL, 1, 'cancelled', 'Tinamad', NULL, '2025-11-08 06:47:42'),
(44, 11, 9, 1, NULL, 1, 'done', NULL, NULL, '2025-11-08 11:53:48'),
(45, 6, 7, 2, NULL, 1, 'cancelled', 'sumasakit ngipin', NULL, '2025-11-08 12:17:43'),
(46, 6, 7, NULL, 'Chika Session', 1, 'done', NULL, NULL, '2025-11-09 09:49:46'),
(47, 16, 7, 4, NULL, 1, 'expired', NULL, NULL, '2025-11-09 09:55:50'),
(48, 12, 7, NULL, 'Lunch time', 1, 'done', NULL, NULL, '2025-11-09 09:57:57'),
(61, 31, 7, 2, NULL, 1, 'done', NULL, 'asd', '2025-11-10 07:32:18'),
(62, 32, 9, 2, NULL, 1, 'done', NULL, NULL, '2025-11-10 07:32:40'),
(63, 32, 8, 1, NULL, 2, 'done', NULL, NULL, '2025-11-10 07:33:48'),
(64, 35, 7, 2, NULL, 1, 'done', NULL, NULL, '2025-11-11 05:51:08'),
(65, 37, 7, 2, NULL, 1, 'expired', NULL, NULL, '2025-11-11 07:57:27'),
(66, 53, 7, 2, NULL, 1, 'done', NULL, NULL, '2026-01-22 04:12:55'),
(67, 55, 7, 1, NULL, 1, 'cancelled', 'Personal Emergency', NULL, '2026-01-22 14:45:28'),
(68, 54, 7, 2, NULL, 1, 'cancelled', 'Technical Issue', NULL, '2026-01-22 14:49:46'),
(69, 55, 7, 1, NULL, 1, 'cancelled', 'Illness', NULL, '2026-01-23 03:18:53'),
(70, 55, 7, 2, NULL, 1, 'cancelled', 'Illness', NULL, '2026-01-23 03:23:18'),
(71, 55, 7, 1, NULL, 1, 'cancelled', 'Personal Emergency', NULL, '2026-01-23 03:37:13'),
(72, 55, 7, 2, NULL, 1, 'cancelled', 'Illness', NULL, '2026-01-23 03:38:09'),
(73, 55, 7, 2, NULL, 1, 'cancelled', 'Illness', NULL, '2026-01-23 03:40:09'),
(74, 55, 7, 2, NULL, 1, 'cancelled', 'Unavoidable Circumstances', NULL, '2026-01-23 03:40:45'),
(75, 56, 7, 1, NULL, 1, 'cancelled', 'Technical Issue', NULL, '2026-01-23 03:42:41'),
(76, 57, 7, 1, NULL, 1, 'cancelled', 'Illness', NULL, '2026-01-23 03:43:18'),
(77, 57, 7, 2, NULL, 1, 'cancelled', 'Illness', NULL, '2026-01-23 03:46:10'),
(78, 58, 7, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 09:08:51'),
(79, 58, 9, 2, NULL, 2, 'done', NULL, NULL, '2026-01-23 09:15:54'),
(80, 59, 9, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 09:21:04'),
(81, 59, 7, 2, NULL, 2, 'done', NULL, NULL, '2026-01-23 09:21:22'),
(82, 60, 9, 1, NULL, 1, 'done', NULL, NULL, '2026-01-23 09:25:25'),
(83, 60, 7, 1, NULL, 2, 'done', NULL, NULL, '2026-01-23 09:26:00'),
(84, 61, 7, 1, NULL, 1, 'done', NULL, NULL, '2026-01-23 09:42:11'),
(85, 61, 9, 1, NULL, 2, 'done', NULL, NULL, '2026-01-23 09:42:29'),
(86, 62, 9, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 09:59:43'),
(87, 62, 7, 1, NULL, 2, 'done', NULL, NULL, '2026-01-23 10:00:12'),
(88, 63, 7, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 10:07:02'),
(89, 63, 9, 4, NULL, 2, 'done', NULL, NULL, '2026-01-23 10:07:22'),
(90, 65, 7, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 10:16:20'),
(91, 65, 9, 4, NULL, 2, 'done', NULL, NULL, '2026-01-23 10:16:36'),
(92, 70, 9, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 10:33:15'),
(93, 70, 7, 1, NULL, 2, 'done', NULL, NULL, '2026-01-23 10:33:40'),
(94, 71, 9, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 10:41:03'),
(95, 71, 7, 1, NULL, 2, 'done', NULL, NULL, '2026-01-23 10:41:42'),
(96, 72, 9, 2, NULL, 1, 'done', NULL, NULL, '2026-01-23 11:00:18'),
(97, 72, 7, 1, NULL, 2, 'expired', NULL, NULL, '2026-01-23 11:00:50'),
(98, 57, 7, 2, NULL, 1, 'cancelled', 'Weather or Natural Disaster', NULL, '2026-01-26 12:17:08'),
(99, 79, 7, 2, NULL, 1, 'cancelled', 'Can\'t Go', NULL, '2026-02-04 06:38:02'),
(100, 79, 9, 1, NULL, 1, 'expired', NULL, NULL, '2026-02-04 07:35:37'),
(101, 82, 7, 1, NULL, 1, 'expired', NULL, NULL, '2026-02-04 08:03:10'),
(102, 84, 7, 2, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-04 08:34:10'),
(103, 85, 7, 2, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-04 08:42:41'),
(104, 86, 7, 2, NULL, 1, 'expired', NULL, NULL, '2026-02-05 03:16:42'),
(105, 88, 7, 2, NULL, 1, 'cancelled', 'Appointment cancellation approved by the administrator. Reason: sample individual', NULL, '2026-02-10 10:08:47'),
(106, 89, 7, 2, NULL, 1, 'cancelled', 'Appointment cancellation approved by the administrator. Reason: sample5', NULL, '2026-02-10 10:46:57'),
(107, 94, 7, 2, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-10 11:11:42'),
(108, 95, 7, 2, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-12 03:59:58'),
(109, 97, 7, 1, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-12 14:53:03'),
(110, 98, 7, 2, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-12 14:57:43'),
(111, 99, 7, 2, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-12 15:01:03'),
(112, 100, 7, 2, NULL, 1, 'cancelled', 'Schedule was cancelled due to an administrator-approved cancellation request.', NULL, '2026-02-12 15:03:50'),
(113, 80, 9, 1, NULL, 1, 'expired', NULL, NULL, '2026-02-12 15:17:31'),
(114, 103, 7, 2, NULL, 1, 'approved', NULL, NULL, '2026-02-18 12:31:35'),
(115, 101, 7, 2, NULL, 1, 'approved', NULL, NULL, '2026-02-18 12:32:41'),
(116, 104, 7, 1, NULL, 1, 'approved', NULL, NULL, '2026-02-18 12:34:16');

-- --------------------------------------------------------

--
-- Table structure for table `appointment_cancellation_requests`
--

CREATE TABLE `appointment_cancellation_requests` (
  `id` int(11) NOT NULL,
  `consultant_id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `appointment_date` date NOT NULL,
  `brief_reason` varchar(255) NOT NULL,
  `detailed_explanation` text DEFAULT NULL,
  `admin_rejection_reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `appointment_cancellation_requests`
--

INSERT INTO `appointment_cancellation_requests` (`id`, `consultant_id`, `appointment_id`, `appointment_date`, `brief_reason`, `detailed_explanation`, `admin_rejection_reason`, `status`, `created_at`, `updated_at`) VALUES
(1, 2, 0, '2026-02-11', 'May Bagyo', 'Di makakapunta', NULL, 'pending', '2026-02-10 10:24:49', '2026-02-10 10:24:49'),
(2, 2, 105, '2026-02-11', 'sample1', 'sample 1', NULL, 'rejected', '2026-02-10 10:31:34', '2026-02-10 10:32:49'),
(3, 2, 105, '2026-02-11', 'sample individual', 'sample 4', NULL, 'approved', '2026-02-10 10:34:17', '2026-02-10 10:37:24'),
(4, 2, 106, '2026-02-11', 'sample5', 'di to reason', NULL, 'approved', '2026-02-10 10:47:21', '2026-02-10 10:47:36');

-- --------------------------------------------------------

--
-- Table structure for table `availability`
--

CREATE TABLE `availability` (
  `availability_id` int(11) NOT NULL,
  `consultant_id` int(11) NOT NULL,
  `available_date` date NOT NULL,
  `time_start` time NOT NULL,
  `time_end` time NOT NULL,
  `mode` enum('face-to-face','online') NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `meeting_link` varchar(255) DEFAULT NULL,
  `max_capacity` int(11) NOT NULL DEFAULT 1,
  `currently_serving_queue_number` int(11) DEFAULT 0,
  `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=Active, 0=Disabled',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `availability`
--

INSERT INTO `availability` (`availability_id`, `consultant_id`, `available_date`, `time_start`, `time_end`, `mode`, `location`, `meeting_link`, `max_capacity`, `currently_serving_queue_number`, `is_active`, `created_at`) VALUES
(1, 2, '2025-10-22', '00:00:00', '00:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 5, 0, 1, '2026-01-20 03:13:02'),
(2, 3, '2025-10-23', '13:00:00', '14:00:00', 'online', NULL, 'https://meet.google.com/abc-defg-hij', 10, 0, 1, '2026-01-20 03:13:02'),
(3, 2, '2025-11-03', '00:00:00', '00:00:00', 'online', NULL, 'https://meet.google.com', 1, 0, 0, '2026-01-20 03:13:02'),
(5, 2, '2025-11-12', '01:10:00', '02:05:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 0, 0, '2026-01-20 03:13:02'),
(6, 2, '2025-11-10', '08:02:00', '09:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 1, 0, '2026-01-20 03:13:02'),
(7, 2, '2025-11-10', '10:01:00', '11:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 5, 0, 0, '2026-01-20 03:13:02'),
(8, 2, '2025-11-10', '22:36:00', '23:36:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 0, 0, '2026-01-20 03:13:02'),
(9, 2, '2025-11-09', '22:00:00', '23:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 4, 0, 1, '2026-01-20 03:13:02'),
(10, 2, '2025-11-10', '13:00:00', '14:00:00', 'online', NULL, 'https://meet.google.com', 15, 0, 0, '2026-01-20 03:13:02'),
(11, 2, '2025-11-21', '10:00:00', '11:00:00', 'face-to-face', 'Registrar Office', NULL, 15, 0, 1, '2026-01-20 03:13:02'),
(12, 2, '2025-11-21', '13:00:00', '14:00:00', 'online', NULL, 'https://meet.google.com', 15, 1, 1, '2026-01-20 03:13:02'),
(13, 2, '2025-11-26', '10:19:00', '11:19:00', 'online', NULL, 'https://meet.google.com', 1, 0, 0, '2026-01-20 03:13:02'),
(14, 2, '2025-11-05', '08:00:00', '09:00:00', 'online', NULL, 'https://meet.google.com', 5, 0, 1, '2026-01-20 03:13:02'),
(15, 2, '2025-11-05', '13:00:00', '14:00:00', 'face-to-face', 'Registrar Office', NULL, 5, 0, 1, '2026-01-20 03:13:02'),
(16, 2, '2025-11-19', '13:23:00', '14:23:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 0, 1, '2026-01-20 03:13:02'),
(17, 2, '2025-11-06', '18:00:00', '19:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 1, '2026-01-20 03:13:02'),
(18, 2, '2025-11-06', '19:55:00', '20:56:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 0, 0, '2026-01-20 03:13:02'),
(19, 2, '2025-11-06', '20:00:00', '21:00:00', 'online', NULL, 'https://meet.google.com', 1, 0, 1, '2026-01-20 03:13:02'),
(20, 2, '2025-11-08', '13:00:00', '14:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 2, 1, '2026-01-20 03:13:02'),
(22, 2, '2025-11-07', '21:00:00', '22:00:00', 'online', NULL, 'https://meet.google.com', 5, 0, 1, '2026-01-20 03:13:02'),
(23, 2, '2025-11-08', '15:00:00', '16:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 1, '2026-01-20 03:13:02'),
(24, 2, '2025-11-09', '15:19:00', '16:19:00', 'face-to-face', NULL, '0', 1, 0, 1, '2026-01-20 03:13:02'),
(31, 2, '2025-11-10', '16:00:00', '17:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 4, 1, 0, '2026-01-20 03:13:02'),
(32, 2, '2025-11-10', '18:00:00', '19:00:00', 'online', NULL, 'https://meet.google.com', 4, 2, 0, '2026-01-20 03:13:02'),
(33, 2, '2025-11-10', '23:00:00', '00:00:00', 'face-to-face', 'Sentry Office', NULL, 3, 0, 1, '2026-01-20 03:13:02'),
(34, 2, '2025-11-19', '15:00:00', '16:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 1, '2026-01-20 03:13:02'),
(35, 2, '2025-11-11', '14:00:00', '15:00:00', 'face-to-face', 'Sentry Office', NULL, 3, 1, 1, '2026-01-20 03:13:02'),
(36, 2, '2025-11-19', '17:00:00', '18:00:00', 'online', NULL, 'https://meet.google.com', 12, 0, 1, '2026-01-20 03:13:02'),
(37, 2, '2025-11-11', '17:00:00', '18:00:00', 'online', NULL, 'https://meet.google.com', 3, 0, 1, '2026-01-20 03:13:02'),
(38, 2, '0000-00-00', '11:05:00', '00:04:00', 'online', NULL, NULL, 5, 0, 1, '2026-01-20 03:13:02'),
(39, 2, '2026-01-21', '11:13:00', '00:13:00', 'face-to-face', 'Registrar Office Room 101', NULL, 4, 0, 0, '2026-01-20 03:13:38'),
(40, 2, '2026-01-21', '11:15:00', '12:14:00', 'face-to-face', 'Registrar Office Room 101', NULL, 4, 0, 0, '2026-01-20 03:14:43'),
(41, 2, '2026-01-21', '13:21:00', '14:20:00', 'face-to-face', 'Registrar Office Room 101', NULL, 5, 0, 0, '2026-01-20 03:20:55'),
(42, 2, '2026-01-21', '12:26:00', '13:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 0, '2026-01-20 03:26:40'),
(43, 2, '0000-00-00', '14:37:00', '15:37:00', 'online', NULL, NULL, 3, 0, 0, '2026-01-20 03:37:43'),
(44, 2, '0000-00-00', '14:37:00', '15:37:00', 'face-to-face', NULL, NULL, 4, 0, 0, '2026-01-20 03:38:37'),
(45, 2, '0000-00-00', '13:40:00', '14:42:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 0, '2026-01-19 20:42:44'),
(46, 2, '0000-00-00', '12:40:00', '13:43:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 0, '2026-01-19 20:43:57'),
(47, 2, '0000-00-00', '15:52:00', '16:52:00', 'face-to-face', NULL, NULL, 1, 0, 1, '2026-01-19 20:52:14'),
(48, 2, '2026-01-21', '13:53:00', '14:53:00', 'face-to-face', 'Registrar Office Room 101', NULL, 4, 0, 1, '2026-01-19 20:54:01'),
(49, 2, '2026-01-21', '15:54:00', '16:54:00', 'face-to-face', 'Registrar Office Room 101', NULL, 5, 0, 1, '2026-01-19 20:54:18'),
(50, 2, '2026-01-23', '13:54:00', '14:54:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 0, '2026-01-21 20:54:49'),
(51, 2, '2026-01-23', '15:54:00', '16:55:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 5, 0, 0, '2026-01-21 20:55:08'),
(52, 2, '2026-01-23', '14:09:00', '16:09:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 0, '2026-01-21 21:09:17'),
(53, 2, '2026-01-22', '12:19:00', '13:09:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 1, 1, '2026-01-21 21:09:44'),
(54, 2, '2026-01-24', '01:49:00', '14:49:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 3, 0, 0, '2026-01-22 07:49:24'),
(55, 2, '2026-01-26', '12:11:00', '12:11:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 0, 0, '2026-01-23 03:11:58'),
(56, 2, '2026-01-24', '13:42:00', '14:42:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 0, '2026-01-22 20:42:12'),
(57, 2, '2026-01-28', '14:42:00', '15:42:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 0, '2026-01-22 20:43:06'),
(58, 2, '2026-01-23', '17:08:00', '18:08:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 2, 0, '2026-01-23 02:08:34'),
(59, 2, '2026-01-23', '17:19:00', '18:19:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 2, 0, '2026-01-23 02:19:51'),
(60, 2, '2026-01-23', '17:25:00', '18:25:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 2, 0, '2026-01-23 02:25:12'),
(61, 2, '2026-01-23', '17:41:00', '18:41:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 2, 0, '2026-01-23 02:42:00'),
(62, 2, '2026-01-23', '17:58:00', '18:58:00', 'face-to-face', NULL, NULL, 2, 2, 1, '2026-01-23 02:58:17'),
(63, 2, '2026-01-23', '18:10:00', '19:06:00', 'face-to-face', NULL, NULL, 2, 2, 1, '2026-01-23 03:06:51'),
(64, 2, '2026-01-23', '18:11:00', '19:08:00', 'face-to-face', NULL, NULL, 2, 0, 1, '2026-01-23 03:08:53'),
(65, 2, '2026-01-23', '18:15:00', '19:16:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 2, 1, '2026-01-23 03:16:10'),
(66, 2, '2026-01-27', '18:19:00', '19:19:00', 'online', NULL, 'https://meet.google.com', 12, 0, 1, '2026-01-23 03:19:42'),
(67, 2, '2026-01-27', '18:27:00', '19:27:00', 'face-to-face', NULL, NULL, 2, 0, 1, '2026-01-23 03:27:54'),
(68, 2, '2026-01-27', '19:29:00', '20:29:00', 'online', NULL, 'https://meet.google.com', 2, 0, 1, '2026-01-23 03:29:58'),
(69, 2, '2026-01-27', '18:30:00', '18:31:00', 'face-to-face', 'Sentry Office', NULL, 2, 0, 1, '2026-01-23 03:30:41'),
(70, 2, '2026-01-23', '18:35:00', '19:32:00', 'online', NULL, 'https://meet.google.com', 2, 2, 1, '2026-01-23 03:33:00'),
(71, 2, '2026-01-23', '18:43:00', '19:40:00', 'online', NULL, 'https://meet.google.com', 2, 2, 1, '2026-01-23 03:40:53'),
(72, 2, '2026-01-23', '19:02:00', '20:00:00', 'online', NULL, 'https://meet.google.com', 2, 1, 1, '2026-01-23 04:00:08'),
(73, 2, '2026-01-24', '13:47:00', '14:47:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 0, '2026-01-23 09:47:51'),
(74, 2, '2026-01-25', '14:54:00', '15:54:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 1, '2026-01-23 16:54:25'),
(75, 2, '2026-01-26', '13:00:00', '14:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 1, '2026-01-23 17:00:52'),
(76, 2, '2026-01-30', '10:30:00', '11:30:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 4, 0, 0, '2026-01-26 12:30:11'),
(77, 2, '2026-01-30', '21:14:00', '22:15:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 0, 0, '2026-01-26 13:15:07'),
(78, 2, '2026-01-28', '00:24:00', '11:25:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 3, 0, 1, '2026-01-26 13:25:07'),
(79, 2, '2026-02-06', '15:37:00', '16:37:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 3, 0, 1, '2026-02-04 06:37:46'),
(80, 2, '2026-02-14', '17:46:00', '18:46:00', 'face-to-face', 'Registrar Office Room 101', NULL, 3, 0, 1, '2026-02-04 07:46:20'),
(81, 2, '2026-02-14', '18:46:00', '19:47:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 1, '2026-02-04 07:47:07'),
(82, 2, '2026-02-05', '17:02:00', '18:02:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 0, '2026-02-04 08:02:51'),
(83, 2, '2026-02-05', '19:28:00', '20:28:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 0, '2026-02-04 08:28:47'),
(84, 2, '2026-02-05', '18:33:00', '19:33:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 3, 0, 0, '2026-02-04 08:33:48'),
(85, 2, '2026-02-05', '21:41:00', '22:41:00', 'face-to-face', 'Sentry Office', NULL, 3, 0, 0, '2026-02-04 08:41:47'),
(86, 2, '2026-02-05', '19:51:00', '20:51:00', 'face-to-face', 'Sentry Office', NULL, 3, 0, 1, '2026-02-04 08:51:47'),
(87, 2, '2026-02-05', '07:11:00', '08:12:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 1, '2026-02-05 03:12:01'),
(88, 2, '2026-02-11', '20:08:00', '21:08:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 3, 0, 0, '2026-02-10 10:08:20'),
(89, 2, '2026-02-11', '07:46:00', '08:46:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 3, 0, 0, '2026-02-10 10:46:36'),
(90, 2, '2026-02-11', '20:58:00', '19:58:00', 'face-to-face', 'Sentry Office', NULL, 2, 0, 0, '2026-02-10 10:58:33'),
(91, 2, '2026-02-26', '20:58:00', '21:58:00', 'face-to-face', 'Registrar Office Room 101', NULL, 1, 0, 1, '2026-02-10 10:59:01'),
(92, 2, '2026-02-13', '20:59:00', '21:59:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 2, 0, 0, '2026-02-10 10:59:24'),
(93, 2, '2026-02-11', '22:00:00', '23:00:00', 'face-to-face', 'Registrar Office Room 101', NULL, 2, 0, 0, '2026-02-10 11:00:25'),
(94, 2, '2026-02-11', '19:07:00', '20:07:00', 'face-to-face', 'Registrar Office', NULL, 2, 0, 0, '2026-02-10 11:07:15'),
(95, 2, '2026-02-12', '12:00:00', '13:00:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 2, 0, 0, '2026-02-12 03:57:59'),
(96, 2, '2026-02-12', '14:00:00', '15:00:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 1, 0, 0, '2026-02-12 11:01:12'),
(97, 2, '2026-02-13', '22:52:00', '23:52:00', 'face-to-face', 'Faculty Office - Room 101', NULL, 1, 0, 0, '2026-02-12 14:52:42'),
(98, 2, '2026-02-13', '22:56:00', '23:56:00', 'face-to-face', 'Registrar Office', NULL, 1, 0, 0, '2026-02-12 14:56:53'),
(99, 2, '2026-02-13', '23:00:00', '12:00:00', 'face-to-face', 'Sentry Office', NULL, 2, 0, 0, '2026-02-12 15:00:40'),
(100, 2, '2026-02-13', '23:03:00', '12:03:00', 'face-to-face', 'Registrar Office', NULL, 2, 0, 0, '2026-02-12 15:03:20'),
(101, 2, '2026-02-18', '22:01:00', '23:01:00', 'face-to-face', 'Faculty Office', NULL, 2, 0, 1, '2026-02-17 14:01:23'),
(102, 2, '2026-02-27', '20:27:00', '21:27:00', 'online', NULL, 'https://meet.google.com', 3, 0, 1, '2026-02-18 12:27:39'),
(103, 2, '2026-02-21', '20:29:00', '21:29:00', 'online', NULL, 'https://meet.jit.si/bpclink-2-20260221-2029-2129-f7c48e39f6', 2, 0, 1, '2026-02-18 12:30:00'),
(104, 2, '2026-02-18', '20:35:00', '21:30:00', 'online', NULL, 'https://meet.jit.si/bpclink-2-20260218-2000-2130-119e18139a', 2, 0, 1, '2026-02-18 12:32:14');

-- --------------------------------------------------------

--
-- Table structure for table `cancellation_requests`
--

CREATE TABLE `cancellation_requests` (
  `id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `requester_id` int(11) NOT NULL,
  `consultant_id` int(11) NOT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','accepted','rejected') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `cancellation_requests`
--

INSERT INTO `cancellation_requests` (`id`, `appointment_id`, `requester_id`, `consultant_id`, `reason`, `status`, `created_at`, `updated_at`) VALUES
(1, 43, 9, 2, 'Tinamad', 'accepted', '2025-11-08 06:48:04', '2025-11-08 06:48:14'),
(2, 28, 7, 2, '', 'accepted', '2025-11-08 11:43:51', '2025-11-08 11:44:04'),
(3, 28, 7, 2, 'a', 'accepted', '2025-11-08 11:43:53', '2025-11-08 11:44:01'),
(4, 30, 7, 2, '', 'accepted', '2025-11-08 11:44:19', '2025-11-08 11:44:30'),
(5, 29, 7, 2, '', 'accepted', '2025-11-08 11:44:21', '2025-11-08 11:44:27'),
(6, 45, 7, 2, 'sumasakit ngipin', 'accepted', '2025-11-08 12:30:49', '2025-11-08 12:30:55'),
(7, 47, 7, 2, 'asd', 'pending', '2025-11-11 03:50:58', '2025-11-11 03:50:58'),
(8, 99, 7, 2, 'Can\'t Go', 'accepted', '2026-02-04 06:38:32', '2026-02-04 06:39:15'),
(9, 100, 9, 2, 'I dont want to go anymore', 'pending', '2026-02-04 07:35:46', '2026-02-04 07:35:46');

-- --------------------------------------------------------

--
-- Table structure for table `consultants`
--

CREATE TABLE `consultants` (
  `consultant_id` int(11) NOT NULL,
  `office_id` int(11) NOT NULL,
  `is_available` tinyint(1) DEFAULT 1,
  `contact_info` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consultants`
--

INSERT INTO `consultants` (`consultant_id`, `office_id`, `is_available`, `contact_info`) VALUES
(2, 1, 1, '09315678636'),
(3, 2, 1, 'j.reyes@school.edu');

-- --------------------------------------------------------

--
-- Table structure for table `consultant_actions`
--

CREATE TABLE `consultant_actions` (
  `id` int(11) NOT NULL,
  `consultant_id` int(11) NOT NULL,
  `action_type` varchar(64) NOT NULL,
  `appointment_id` int(11) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consultant_actions`
--

INSERT INTO `consultant_actions` (`id`, `consultant_id`, `action_type`, `appointment_id`, `details`, `created_at`) VALUES
(1, 2, 'record_minutes', 37, 'len=11', '2025-11-07 14:29:02'),
(2, 2, 'record_minutes', 31, 'len=3', '2025-11-08 05:22:50'),
(3, 2, 'record_minutes', 41, 'len=5', '2025-11-08 05:53:41'),
(4, 2, 'cancel_appointment', 42, 'a', '2025-11-08 06:09:55'),
(5, 2, 'cancel_appointment', 42, 'a', '2025-11-08 06:09:58'),
(6, 2, 'cancel_appointment', 4, 'asd', '2025-11-08 06:18:36'),
(7, 2, 'cancel_appointment', 4, 'asd', '2025-11-08 06:18:39'),
(8, 2, 'cancel_appointment', 4, 'asd', '2025-11-08 06:18:43'),
(9, 2, 'cancel_appointment', 4, 'asd', '2025-11-08 06:18:46'),
(10, 2, 'cancel_appointment', 4, 'asd', '2025-11-08 06:18:49'),
(11, 2, 'cancel_appointment', 4, 'asd', '2025-11-08 06:24:55'),
(12, 2, 'record_minutes', 46, 'len=4', '2025-11-10 02:37:08'),
(13, 2, 'record_minutes', 49, 'len=4', '2025-11-10 02:39:05'),
(14, 2, 'record_minutes', 50, 'len=4', '2025-11-10 02:41:50'),
(15, 2, 'record_minutes', 51, 'len=4', '2025-11-10 02:53:09'),
(16, 2, 'record_minutes', 52, 'len=1', '2025-11-10 02:53:21'),
(17, 2, 'record_minutes', 53, 'len=3', '2025-11-10 02:58:11'),
(18, 2, 'record_minutes', 54, 'len=1', '2025-11-10 02:58:30'),
(19, 2, 'record_minutes', 55, 'len=1', '2025-11-10 03:01:55'),
(20, 2, 'record_minutes', 56, 'len=1', '2025-11-10 03:03:32'),
(21, 2, 'record_minutes', 57, 'len=1', '2025-11-10 03:08:34'),
(22, 2, 'record_minutes', 58, 'len=1', '2025-11-10 03:12:03'),
(23, 2, 'record_minutes', 59, 'len=1', '2025-11-10 03:13:20'),
(24, 2, 'record_minutes', 60, 'len=1', '2025-11-10 03:13:40'),
(25, 2, 'record_minutes', 61, 'len=4', '2025-11-10 13:38:13'),
(26, 2, 'record_minutes', 62, 'len=4', '2025-11-10 13:38:21'),
(27, 2, 'record_minutes', 63, 'len=4', '2025-11-10 13:38:28'),
(28, 2, 'upload_audio', 48, 'path=/CapstoneProject/uploads/session_audio/appointment_48_1762784267.webm', '2025-11-10 14:17:47'),
(29, 2, 'upload_audio', 48, 'path=/CapstoneProject/uploads/session_audio/appointment_48_1762784934.webm', '2025-11-10 14:28:54'),
(30, 2, 'record_minutes', 48, 'len=98', '2025-11-10 15:27:51'),
(31, 2, 'upload_audio', 47, 'path=/CapstoneProject/uploads/session_audio/appointment_47_1762792888.m4a', '2025-11-10 16:41:28'),
(32, 2, 'upload_audio', 47, 'path=/CapstoneProject/uploads/session_audio/appointment_47_1762792896.m4a', '2025-11-10 16:41:36'),
(33, 2, 'upload_audio', 47, 'path=/CapstoneProject/uploads/session_audio/appointment_47_1762792946.m4a', '2025-11-10 16:42:26'),
(34, 2, 'delete_recording', 47, 'id=5;path=/CapstoneProject/uploads/session_audio/appointment_47_1762792946.m4a', '2025-11-10 17:49:15'),
(35, 2, 'delete_recording', 47, 'id=4;path=/CapstoneProject/uploads/session_audio/appointment_47_1762792896.m4a', '2025-11-10 17:49:17'),
(36, 2, 'delete_recording', 47, 'id=3;path=/CapstoneProject/uploads/session_audio/appointment_47_1762792888.m4a', '2025-11-10 17:49:19'),
(37, 2, 'upload_audio', 47, 'path=/CapstoneProject/uploads/session_audio/appointment_47_1762797215.m4a', '2025-11-10 17:53:35'),
(38, 2, 'delete_recording', 47, 'id=6;path=/CapstoneProject/uploads/session_audio/appointment_47_1762797215.m4a', '2025-11-10 17:54:53'),
(39, 2, 'upload_audio', 47, 'path=/CapstoneProject/uploads/session_audio/appointment_47_1762797401.m4a', '2025-11-10 17:56:41'),
(40, 2, 'delete_recording', 47, 'id=7;path=/CapstoneProject/uploads/session_audio/appointment_47_1762797401.m4a', '2025-11-10 17:56:46'),
(41, 2, 'delete_recording', 48, 'id=1;path=/CapstoneProject/uploads/session_audio/appointment_48_1762784267.webm', '2025-11-11 07:08:16'),
(42, 2, 'delete_recording', 48, 'id=2;path=/CapstoneProject/uploads/session_audio/appointment_48_1762784934.webm', '2025-11-11 07:08:17'),
(43, 2, 'record_minutes', 64, 'len=13', '2025-11-11 07:53:12'),
(44, 2, 'record_minutes', 66, 'len=13', '2026-01-22 04:21:47'),
(45, 2, 'cancel_appointment', 67, 'Personal Emergency', '2026-01-23 03:16:25'),
(46, 2, 'cancel_appointment', 69, 'Illness', '2026-01-23 03:19:17'),
(47, 2, 'cancel_appointment', 70, 'Illness', '2026-01-23 03:23:33'),
(48, 2, 'cancel_appointment', 71, 'Personal Emergency', '2026-01-23 03:37:46'),
(49, 2, 'cancel_appointment', 72, 'Illness', '2026-01-23 03:39:01'),
(50, 2, 'cancel_appointment', 73, 'Illness', '2026-01-23 03:40:25'),
(51, 2, 'cancel_appointment', 76, 'Illness', '2026-01-23 03:44:19'),
(52, 2, 'cancel_appointment', 77, 'Illness', '2026-01-23 03:46:46'),
(53, 2, 'record_minutes', 78, 'len=1', '2026-01-23 09:17:22'),
(54, 2, 'record_minutes', 79, 'len=1', '2026-01-23 09:19:09'),
(55, 2, 'record_minutes', 80, 'len=1', '2026-01-23 09:21:33'),
(56, 2, 'record_minutes', 81, 'len=1', '2026-01-23 09:24:59'),
(57, 2, 'record_minutes', 82, 'len=1', '2026-01-23 09:26:09'),
(58, 2, 'record_minutes', 83, 'len=1', '2026-01-23 09:41:48'),
(59, 2, 'record_minutes', 84, 'len=1', '2026-01-23 09:42:38'),
(60, 2, 'record_minutes', 85, 'len=1', '2026-01-23 09:44:19'),
(61, 2, 'record_minutes', 86, 'len=2', '2026-01-23 10:00:29'),
(62, 2, 'record_minutes', 86, 'len=2', '2026-01-23 10:00:33'),
(63, 2, 'record_minutes', 87, 'len=2', '2026-01-23 10:07:49'),
(64, 2, 'record_minutes', 88, 'len=1', '2026-01-23 10:13:38'),
(65, 2, 'record_minutes', 89, 'len=2', '2026-01-23 10:14:27'),
(66, 2, 'record_minutes', 90, 'len=3', '2026-01-23 10:16:47'),
(67, 2, 'record_minutes', 91, 'len=19', '2026-01-23 10:32:27'),
(68, 2, 'record_minutes', 92, 'len=4', '2026-01-23 10:48:36'),
(69, 2, 'record_minutes', 92, 'len=4', '2026-01-23 10:48:39'),
(70, 2, 'record_minutes', 93, 'len=2', '2026-01-23 10:48:42'),
(71, 2, 'record_minutes', 94, 'len=2', '2026-01-23 10:48:49'),
(72, 2, 'record_minutes', 95, 'len=3', '2026-01-23 10:53:06'),
(73, 2, 'record_minutes', 96, 'len=1', '2026-01-23 11:19:09');

-- --------------------------------------------------------

--
-- Table structure for table `consultant_services`
--

CREATE TABLE `consultant_services` (
  `consultant_id` int(11) NOT NULL,
  `offer_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consultant_services`
--

INSERT INTO `consultant_services` (`consultant_id`, `offer_id`) VALUES
(2, 1),
(2, 2),
(2, 4),
(3, 3),
(3, 4);

-- --------------------------------------------------------

--
-- Table structure for table `consultees`
--

CREATE TABLE `consultees` (
  `consultee_id` int(11) NOT NULL,
  `position` varchar(255) DEFAULT NULL,
  `year_level` varchar(20) DEFAULT NULL COMMENT 'Student year level',
  `section` varchar(50) DEFAULT NULL COMMENT 'Student section',
  `course` varchar(100) DEFAULT NULL COMMENT 'Student course/program'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consultees`
--

INSERT INTO `consultees` (`consultee_id`, `position`, `year_level`, `section`, `course`) VALUES
(2, NULL, NULL, NULL, NULL),
(4, 'Student', NULL, NULL, NULL),
(7, 'Student, Student Organization Officer', '4', 'B', 'BSIS'),
(8, 'Student, President', NULL, NULL, NULL),
(9, 'Student, Student Organization Officer', '4', 'A', 'BSAIS'),
(10, 'Student', NULL, NULL, NULL),
(11, 'Student, Student Organization Officer', NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `actor_id` int(11) DEFAULT NULL,
  `type` varchar(50) NOT NULL DEFAULT 'info',
  `title` varchar(255) NOT NULL,
  `body` text DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data`)),
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `priority` tinyint(4) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `expires_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `actor_id`, `type`, `title`, `body`, `url`, `data`, `is_read`, `priority`, `created_at`, `expires_at`) VALUES
(1, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on 2025-11-21 (10:00 - 11:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":29}', 1, 0, '2025-11-07 13:46:29', NULL),
(2, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on 2025-11-19 (13:23 - 14:23) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":30}', 1, 0, '2025-11-07 13:53:17', NULL),
(3, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Chika Session with Maria Santos on 2025-11-08 (13:00 - 14:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":31}', 1, 0, '2025-11-07 13:54:44', NULL),
(4, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Chika with Maria Santos on 2025-11-07 (20:00 - 21:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":32}', 1, 0, '2025-11-07 18:51:56', NULL),
(5, 2, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on 2025-11-07 (21:00 - 22:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":36}', 1, 0, '2025-11-07 22:24:30', NULL),
(6, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on 2025-11-07 (21:00 - 22:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":37}', 1, 0, '2025-11-07 22:26:07', NULL),
(7, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on 2025-11-07 (21:00 - 22:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":38}', 1, 0, '2025-11-07 22:28:25', NULL),
(8, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on 2025-11-08 (15:00 - 16:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":39}', 1, 0, '2025-11-08 13:18:07', NULL),
(9, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for ID Replacement with Maria Santos on 2025-11-08 (13:00 - 14:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":40}', 1, 0, '2025-11-08 13:18:15', NULL),
(10, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Mag aapply sa Dean\'s List with Maria Santos on 2025-11-08 (13:00 - 14:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":41}', 1, 0, '2025-11-08 13:49:30', NULL),
(11, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Magpapaconsult with Maria Santos on 2025-11-08 (15:00 - 16:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":42}', 1, 0, '2025-11-08 13:53:18', NULL),
(12, 9, 2, 'info', 'Reschedule proposal from your consultant', 'Your consultant proposed a new date/time for your appointment. Click to review.', '/CapstoneProject/consultee_php/reschedule_requests.php', '{\"request_id\":1}', 1, 0, '2025-11-08 14:19:08', NULL),
(13, 2, 9, 'info', 'Reschedule accepted', 'The consultee accepted your reschedule proposal. The appointment was moved to the new slot.', '/CapstoneProject/consultant_php/appointment.php', NULL, 1, 0, '2025-11-08 14:19:18', NULL),
(14, 9, 2, 'info', 'Your appointment was cancelled', 'Your appointment for Document Requests on 2025-11-09 was cancelled. Reason: asd', '/CapstoneProject/consultee_php/my_appointments.php', '{\"appointment_id\":4}', 1, 0, '2025-11-08 14:24:58', NULL),
(15, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on 2025-11-10 (08:02 - 10:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":43}', 1, 0, '2025-11-08 14:47:42', NULL),
(16, 2, 9, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '/CapstoneProject/consultant_php/cancellation_requests.php', '{\"request_id\":1,\"appointment_id\":43}', 1, 0, '2025-11-08 14:48:04', NULL),
(17, 9, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '/CapstoneProject/consultee_php/my_appointments.php', '{\"appointment_id\":43}', 1, 0, '2025-11-08 14:48:14', NULL),
(18, 2, 7, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '/CapstoneProject/consultant_php/cancellation_requests.php', '{\"request_id\":2,\"appointment_id\":28}', 1, 0, '2025-11-08 19:43:51', NULL),
(19, 2, 7, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '/CapstoneProject/consultant_php/cancellation_requests.php', '{\"request_id\":3,\"appointment_id\":28}', 1, 0, '2025-11-08 19:43:53', NULL),
(20, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '/CapstoneProject/consultee_php/my_appointments.php', '{\"appointment_id\":28}', 1, 0, '2025-11-08 19:44:01', NULL),
(21, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '/CapstoneProject/consultee_php/my_appointments.php', '{\"appointment_id\":28}', 1, 0, '2025-11-08 19:44:04', NULL),
(22, 2, 7, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '/CapstoneProject/consultant_php/cancellation_requests.php', '{\"request_id\":4,\"appointment_id\":30}', 1, 0, '2025-11-08 19:44:19', NULL),
(23, 2, 7, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '/CapstoneProject/consultant_php/cancellation_requests.php', '{\"request_id\":5,\"appointment_id\":29}', 1, 0, '2025-11-08 19:44:21', NULL),
(24, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '/CapstoneProject/consultee_php/my_appointments.php', '{\"appointment_id\":29}', 1, 0, '2025-11-08 19:44:27', NULL),
(25, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '/CapstoneProject/consultee_php/my_appointments.php', '{\"appointment_id\":30}', 1, 0, '2025-11-08 19:44:30', NULL),
(26, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on 2025-11-21 (10:00 - 11:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":44}', 1, 0, '2025-11-08 19:53:48', NULL),
(27, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on 2025-11-10 (08:02 - 10:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":45}', 1, 0, '2025-11-08 20:17:43', NULL),
(28, 2, 7, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '/CapstoneProject/consultant_php/cancellation_requests.php', '{\"request_id\":6,\"appointment_id\":45}', 1, 0, '2025-11-08 20:30:49', NULL),
(29, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '/CapstoneProject/consultee_php/my_appointments.php', '{\"appointment_id\":45}', 1, 0, '2025-11-08 20:30:55', NULL),
(30, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Chika Session with Maria Santos on 2025-11-10 (08:02 - 10:00) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":46}', 1, 0, '2025-11-09 17:49:46', NULL),
(31, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for ID Replacement with Maria Santos on 2025-11-19 (13:23 - 14:23) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":47}', 1, 0, '2025-11-09 17:55:50', NULL),
(32, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for ID Replacement on 2025-11-19 (13:23 - 14:23).', '/consultant_php/appointment.php', '{\"appointment_id\":47}', 1, 0, '2025-11-09 17:55:50', NULL),
(33, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Lunch time with Maria Santos on November, 21, 2025 (1:00 PM - 2:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":48}', 1, 0, '2025-11-09 17:57:57', NULL),
(34, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Lunch time on November, 21, 2025 (1:00 PM - 2:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":48}', 1, 0, '2025-11-09 17:57:57', NULL),
(35, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on November, 10, 2025 (9:00 AM - 10:00 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":49}', 1, 0, '2025-11-10 10:36:51', NULL),
(36, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on November, 10, 2025 (9:00 AM - 10:00 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":49}', 1, 0, '2025-11-10 10:36:51', NULL),
(37, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Chika Session on November, 10, 2025 (8:02 AM - 9:00 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":46}', 1, 0, '2025-11-10 10:37:08', NULL),
(38, 8, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on November, 10, 2025 (9:00 AM - 10:00 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":50}', 1, 0, '2025-11-10 10:38:50', NULL),
(39, 2, 8, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Document Requests on November, 10, 2025 (9:00 AM - 10:00 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":50}', 1, 0, '2025-11-10 10:38:50', NULL),
(40, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on November, 10, 2025 (9:00 AM - 10:00 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":49}', 1, 0, '2025-11-10 10:39:05', NULL),
(41, 8, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on November, 10, 2025 (9:00 AM - 10:00 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":50}', 1, 0, '2025-11-10 10:41:50', NULL),
(42, 8, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Papa-check Project with Maria Santos on November, 10, 2025 (9:01 AM - 10:01 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":51}', 1, 0, '2025-11-10 10:52:15', NULL),
(43, 2, 8, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Papa-check Project on November, 10, 2025 (9:01 AM - 10:01 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":51}', 1, 0, '2025-11-10 10:52:15', NULL),
(44, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on November, 10, 2025 (9:01 AM - 10:01 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":52}', 1, 0, '2025-11-10 10:52:46', NULL),
(45, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on November, 10, 2025 (9:01 AM - 10:01 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":52}', 1, 0, '2025-11-10 10:52:46', NULL),
(46, 8, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Papa-check Project on November, 10, 2025 (9:01 AM - 10:01 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":51}', 1, 0, '2025-11-10 10:53:09', NULL),
(47, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on November, 10, 2025 (9:01 AM - 10:01 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":52}', 1, 0, '2025-11-10 10:53:21', NULL),
(48, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on November, 10, 2025 (11:03 AM - 11:40 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":53}', 1, 0, '2025-11-10 10:57:37', NULL),
(49, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on November, 10, 2025 (11:03 AM - 11:40 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":53}', 1, 0, '2025-11-10 10:57:37', NULL),
(50, 8, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 10, 2025 (11:03 AM - 11:40 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":54}', 1, 0, '2025-11-10 10:58:02', NULL),
(51, 2, 8, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on November, 10, 2025 (11:03 AM - 11:40 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":54}', 1, 0, '2025-11-10 10:58:02', NULL),
(52, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on November, 10, 2025 (11:03 AM - 11:40 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":53}', 1, 0, '2025-11-10 10:58:11', NULL),
(53, 8, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Clearance Signing on November, 10, 2025 (11:03 AM - 11:40 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":54}', 1, 0, '2025-11-10 10:58:30', NULL),
(54, 8, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on November, 10, 2025 (11:04 AM - 11:50 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":55}', 1, 0, '2025-11-10 11:01:20', NULL),
(55, 2, 8, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Document Requests on November, 10, 2025 (11:04 AM - 11:50 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":55}', 1, 0, '2025-11-10 11:01:20', NULL),
(56, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on November, 10, 2025 (11:04 AM - 11:50 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":56}', 1, 0, '2025-11-10 11:01:47', NULL),
(57, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on November, 10, 2025 (11:04 AM - 11:50 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":56}', 1, 0, '2025-11-10 11:01:47', NULL),
(58, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on November, 10, 2025 (11:04 AM - 11:50 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":56}', 1, 0, '2025-11-10 11:01:55', NULL),
(59, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for ID Replacement with Maria Santos on November, 10, 2025 (11:05 AM - 11:55 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":57}', 1, 0, '2025-11-10 11:07:55', NULL),
(60, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for ID Replacement on November, 10, 2025 (11:05 AM - 11:55 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":57}', 1, 0, '2025-11-10 11:07:55', NULL),
(61, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 10, 2025 (11:05 AM - 11:55 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":58}', 1, 0, '2025-11-10 11:08:23', NULL),
(62, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on November, 10, 2025 (11:05 AM - 11:55 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":58}', 1, 0, '2025-11-10 11:08:23', NULL),
(63, 9, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Clearance Signing on November, 10, 2025 (11:05 AM - 11:55 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":58}', 1, 0, '2025-11-10 11:08:34', NULL),
(64, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 10, 2025 (11:06 AM - 11:50 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":59}', 1, 0, '2025-11-10 11:12:52', NULL),
(65, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on November, 10, 2025 (11:06 AM - 11:50 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":59}', 1, 0, '2025-11-10 11:12:52', NULL),
(66, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 10, 2025 (11:06 AM - 11:50 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":60}', 1, 0, '2025-11-10 11:13:12', NULL),
(67, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on November, 10, 2025 (11:06 AM - 11:50 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":60}', 1, 0, '2025-11-10 11:13:12', NULL),
(68, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Clearance Signing on November, 10, 2025 (11:06 AM - 11:50 AM). Please proceed to the consultation area.', '/consultee_php/my_appointments.php', '{\"appointment_id\":60}', 1, 0, '2025-11-10 11:13:20', NULL),
(69, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 10, 2025 (4:00 PM - 5:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":61}', 1, 0, '2025-11-10 15:32:18', NULL),
(70, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on November, 10, 2025 (4:00 PM - 5:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":61}', 1, 0, '2025-11-10 15:32:18', NULL),
(71, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 10, 2025 (6:00 PM - 7:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":62}', 1, 0, '2025-11-10 15:32:40', NULL),
(72, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on November, 10, 2025 (6:00 PM - 7:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":62}', 1, 0, '2025-11-10 15:32:40', NULL),
(73, 8, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on November, 10, 2025 (6:00 PM - 7:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":63}', 1, 0, '2025-11-10 15:33:48', NULL),
(74, 2, 8, 'appointment_booked', 'New appointment', 'John Daniel has booked an appointment for Document Requests on November, 10, 2025 (6:00 PM - 7:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":63}', 1, 0, '2025-11-10 15:33:48', NULL),
(75, 8, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on November, 10, 2025 (6:00 PM - 7:00 PM). Please proceed to the consultation.', '/consultee_php/my_appointments.php', '{\"appointment_id\":63}', 0, 0, '2025-11-10 21:38:21', NULL),
(76, 2, 7, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '../consultant_php/cancellation_requests.php', '{\"request_id\":7,\"appointment_id\":47}', 1, 0, '2025-11-11 11:50:58', NULL),
(77, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 11, 2025 (2:00 PM - 3:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":64}', 1, 0, '2025-11-11 13:51:08', NULL),
(78, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on November, 11, 2025 (2:00 PM - 3:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":64}', 1, 0, '2025-11-11 13:51:08', NULL),
(79, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on November, 11, 2025 (5:00 PM - 6:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":65}', 1, 0, '2025-11-11 15:57:27', NULL),
(80, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on November, 11, 2025 (5:00 PM - 6:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":65}', 1, 0, '2025-11-11 15:57:27', NULL),
(81, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 22, 2026 (12:30 PM - 1:09 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":66}', 1, 0, '2026-01-22 12:12:55', NULL),
(82, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 22, 2026 (12:30 PM - 1:09 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":66}', 1, 0, '2026-01-22 12:12:55', NULL),
(83, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 24, 2026 (1:54 PM - 2:54 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":67}', 1, 0, '2026-01-22 22:45:28', NULL),
(84, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 24, 2026 (1:54 PM - 2:54 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":67}', 1, 0, '2026-01-22 22:45:28', NULL),
(85, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment with Maria Santos on January 24, 2026 (1:54 PM - 2:54 PM) has been cancelled due to: Personal Emergency', '../consultee_php/setappointment.php', '{\"reason\":\"Personal Emergency\",\"date\":\"2026-01-24\"}', 1, 0, '2026-01-22 22:45:51', NULL),
(86, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 24, 2026 (1:49 AM - 2:49 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":68}', 1, 0, '2026-01-22 22:49:46', NULL),
(87, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 24, 2026 (1:49 AM - 2:49 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":68}', 1, 0, '2026-01-22 22:49:46', NULL),
(88, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment with Maria Santos on January 24, 2026 (3:54 PM - 4:55 PM (and 1 more time slot)) has been cancelled due to: Illness', '../consultee_php/setappointment.php', '{\"reason\":\"Illness\",\"date\":\"2026-01-24\"}', 1, 0, '2026-01-22 22:50:26', NULL),
(89, 7, 2, 'reschedule_proposed', 'Reschedule proposal from your consultant', 'Your consultant proposed a new date/time for your appointment. Click to review.', '../consultee_php/reschedule_requests.php', '{\"request_id\":2}', 1, 0, '2026-01-23 11:11:40', NULL),
(90, 2, 7, 'info', 'Reschedule accepted', 'The consultee accepted your reschedule proposal. The appointment was moved to the new slot.', '../consultant_php/appointment.php', NULL, 1, 0, '2026-01-23 11:11:58', NULL),
(91, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Document Requests on 2026-01-26 was cancelled. Reason: Personal Emergency', '../consultee_php/my_appointments.php', '{\"appointment_id\":67}', 1, 0, '2026-01-23 11:16:29', NULL),
(92, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 26, 2026 (12:11 PM - 12:11 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":69}', 1, 0, '2026-01-23 11:18:53', NULL),
(93, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 26, 2026 (12:11 PM - 12:11 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":69}', 1, 0, '2026-01-23 11:18:53', NULL),
(94, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Document Requests on 2026-01-26 was cancelled. Reason: Illness', '../consultee_php/my_appointments.php', '{\"appointment_id\":69}', 1, 0, '2026-01-23 11:19:21', NULL),
(95, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 26, 2026 (12:11 PM - 12:11 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":70}', 1, 0, '2026-01-23 11:23:18', NULL),
(96, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 26, 2026 (12:11 PM - 12:11 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":70}', 1, 0, '2026-01-23 11:23:18', NULL),
(97, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Clearance Signing on 2026-01-26 was cancelled. Reason: Illness', '../consultee_php/my_appointments.php', '{\"appointment_id\":70}', 1, 0, '2026-01-23 11:23:37', NULL),
(98, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 26, 2026 (12:11 PM - 12:11 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":71}', 1, 0, '2026-01-23 11:37:13', NULL),
(99, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 26, 2026 (12:11 PM - 12:11 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":71}', 1, 0, '2026-01-23 11:37:13', NULL),
(100, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Document Requests on 2026-01-26 was cancelled. Reason: Personal Emergency', '../consultee_php/my_appointments.php', '{\"appointment_id\":71}', 1, 0, '2026-01-23 11:37:50', NULL),
(101, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 26, 2026 (12:11 PM - 12:11 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":72}', 1, 0, '2026-01-23 11:38:09', NULL),
(102, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 26, 2026 (12:11 PM - 12:11 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":72}', 1, 0, '2026-01-23 11:38:09', NULL),
(103, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Clearance Signing on 2026-01-26 was cancelled. Reason: Illness', '../consultee_php/my_appointments.php', '{\"appointment_id\":72}', 1, 0, '2026-01-23 11:39:05', NULL),
(104, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 26, 2026 (12:11 PM - 12:11 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":73}', 1, 0, '2026-01-23 11:40:09', NULL),
(105, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 26, 2026 (12:11 PM - 12:11 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":73}', 1, 0, '2026-01-23 11:40:09', NULL),
(106, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Clearance Signing on 2026-01-26 was cancelled. Reason: Illness', '../consultee_php/my_appointments.php', '{\"appointment_id\":73}', 1, 0, '2026-01-23 11:40:28', NULL),
(107, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 26, 2026 (12:11 PM - 12:11 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":74}', 1, 0, '2026-01-23 11:40:45', NULL),
(108, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 26, 2026 (12:11 PM - 12:11 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":74}', 1, 0, '2026-01-23 11:40:45', NULL),
(109, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 24, 2026 (1:42 PM - 2:42 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":75}', 1, 0, '2026-01-23 11:42:41', NULL),
(110, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 24, 2026 (1:42 PM - 2:42 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":75}', 1, 0, '2026-01-23 11:42:41', NULL),
(111, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 28, 2026 (2:42 PM - 3:42 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":76}', 1, 0, '2026-01-23 11:43:18', NULL),
(112, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 28, 2026 (2:42 PM - 3:42 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":76}', 1, 0, '2026-01-23 11:43:18', NULL),
(113, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment with Maria Santos on January 24, 2026 (1:42 PM - 2:42 PM) has been cancelled due to: Illness', '../consultee_php/setappointment.php', '{\"reason\":\"Illness\",\"date\":\"2026-01-24\"}', 1, 0, '2026-01-23 11:44:07', NULL),
(114, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Document Requests on 2026-01-28 was cancelled. Reason: Illness', '../consultee_php/my_appointments.php', '{\"appointment_id\":76}', 1, 0, '2026-01-23 11:44:23', NULL),
(115, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 28, 2026 (2:42 PM - 3:42 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":77}', 1, 0, '2026-01-23 11:46:10', NULL),
(116, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 28, 2026 (2:42 PM - 3:42 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":77}', 1, 0, '2026-01-23 11:46:10', NULL),
(117, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment for Clearance Signing on 2026-01-28 was cancelled. Reason: Illness', '../consultee_php/my_appointments.php', '{\"appointment_id\":77}', 1, 0, '2026-01-23 11:46:50', NULL),
(118, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (5:08 PM - 6:08 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":78}', 1, 0, '2026-01-23 17:08:51', NULL),
(119, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 23, 2026 (5:08 PM - 6:08 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":78}', 1, 0, '2026-01-23 17:08:51', NULL),
(120, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (5:08 PM - 6:08 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":79}', 1, 0, '2026-01-23 17:15:54', NULL),
(121, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on January, 23, 2026 (5:08 PM - 6:08 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":79}', 1, 0, '2026-01-23 17:15:54', NULL),
(122, 9, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Clearance Signing on January, 23, 2026 (5:08 PM - 6:08 PM). Please proceed to the consultation.', '/consultee_php/my_appointments.php', '{\"appointment_id\":79}', 1, 0, '2026-01-23 17:17:22', NULL),
(123, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (5:19 PM - 6:19 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":80}', 1, 0, '2026-01-23 17:21:04', NULL),
(124, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on January, 23, 2026 (5:19 PM - 6:19 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":80}', 1, 0, '2026-01-23 17:21:04', NULL),
(125, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (5:19 PM - 6:19 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":81}', 1, 0, '2026-01-23 17:21:22', NULL),
(126, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 23, 2026 (5:19 PM - 6:19 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":81}', 1, 0, '2026-01-23 17:21:22', NULL),
(127, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Clearance Signing on January, 23, 2026 (5:19 PM - 6:19 PM). Please proceed to the consultation.', '/consultee_php/my_appointments.php', '{\"appointment_id\":81}', 1, 0, '2026-01-23 17:21:33', NULL),
(128, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (5:25 PM - 6:25 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":82}', 1, 0, '2026-01-23 17:25:25', NULL),
(129, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Document Requests on January, 23, 2026 (5:25 PM - 6:25 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":82}', 1, 0, '2026-01-23 17:25:25', NULL),
(130, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (5:25 PM - 6:25 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":83}', 1, 0, '2026-01-23 17:26:00', NULL),
(131, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 23, 2026 (5:25 PM - 6:25 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":83}', 1, 0, '2026-01-23 17:26:00', NULL),
(132, 7, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on January, 23, 2026 (5:25 PM - 6:25 PM). Please proceed to the consultation.', '/consultee_php/my_appointments.php', '{\"appointment_id\":83}', 1, 0, '2026-01-23 17:26:09', NULL),
(133, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (5:41 PM - 6:41 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":84}', 1, 0, '2026-01-23 17:42:11', NULL),
(134, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 23, 2026 (5:41 PM - 6:41 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":84}', 1, 0, '2026-01-23 17:42:11', NULL),
(135, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (5:41 PM - 6:41 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":85}', 1, 0, '2026-01-23 17:42:29', NULL),
(136, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Document Requests on January, 23, 2026 (5:41 PM - 6:41 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":85}', 1, 0, '2026-01-23 17:42:29', NULL),
(137, 9, 0, 'queue_your_turn', 'It\'s your turn', 'It\'s your turn for your appointment for Document Requests on January, 23, 2026 (5:41 PM - 6:41 PM). Please proceed to the consultation.', '/consultee_php/my_appointments.php', '{\"appointment_id\":85}', 1, 0, '2026-01-23 17:42:38', NULL),
(138, 9, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment with Maria Santos on January 23, 2026 (2:09 PM - 4:09 PM (and 4 more time slots)) has been cancelled due to: Personal Emergency', '../consultee_php/setappointment.php', '{\"reason\":\"Personal Emergency\",\"date\":\"2026-01-23\"}', 1, 0, '2026-01-23 17:43:39', NULL),
(139, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (5:58 PM - 6:58 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":86}', 1, 0, '2026-01-23 17:59:43', NULL),
(140, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on January, 23, 2026 (5:58 PM - 6:58 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":86}', 1, 0, '2026-01-23 17:59:43', NULL),
(141, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (5:58 PM - 6:58 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":87}', 1, 0, '2026-01-23 18:00:12', NULL),
(142, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 23, 2026 (5:58 PM - 6:58 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":87}', 1, 0, '2026-01-23 18:00:12', NULL),
(143, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (6:10 PM - 7:06 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":88}', 1, 0, '2026-01-23 18:07:02', NULL),
(144, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 23, 2026 (6:10 PM - 7:06 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":88}', 1, 0, '2026-01-23 18:07:02', NULL),
(145, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for ID Replacement with Maria Santos on January, 23, 2026 (6:10 PM - 7:06 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":89}', 1, 0, '2026-01-23 18:07:22', NULL),
(146, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for ID Replacement on January, 23, 2026 (6:10 PM - 7:06 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":89}', 1, 0, '2026-01-23 18:07:22', NULL),
(147, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (6:15 PM - 7:16 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":90}', 1, 0, '2026-01-23 18:16:20', NULL),
(148, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 23, 2026 (6:15 PM - 7:16 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":90}', 1, 0, '2026-01-23 18:16:20', NULL),
(149, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for ID Replacement with Maria Santos on January, 23, 2026 (6:15 PM - 7:16 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":91}', 1, 0, '2026-01-23 18:16:36', NULL),
(150, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for ID Replacement on January, 23, 2026 (6:15 PM - 7:16 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":91}', 1, 0, '2026-01-23 18:16:36', NULL),
(151, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (6:35 PM - 7:32 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":92}', 1, 0, '2026-01-23 18:33:15', NULL),
(152, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on January, 23, 2026 (6:35 PM - 7:32 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":92}', 1, 0, '2026-01-23 18:33:15', NULL),
(153, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (6:35 PM - 7:32 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":93}', 1, 0, '2026-01-23 18:33:40', NULL),
(154, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 23, 2026 (6:35 PM - 7:32 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":93}', 1, 0, '2026-01-23 18:33:40', NULL),
(155, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (6:43 PM - 7:40 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":94}', 1, 0, '2026-01-23 18:41:03', NULL),
(156, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on January, 23, 2026 (6:43 PM - 7:40 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":94}', 1, 0, '2026-01-23 18:41:03', NULL),
(157, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (6:43 PM - 7:40 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":95}', 1, 0, '2026-01-23 18:41:42', NULL),
(158, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 23, 2026 (6:43 PM - 7:40 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":95}', 1, 0, '2026-01-23 18:41:42', NULL),
(159, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 23, 2026 (7:02 PM - 8:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":96}', 1, 0, '2026-01-23 19:00:18', NULL),
(160, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Clearance Signing on January, 23, 2026 (7:02 PM - 8:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":96}', 1, 0, '2026-01-23 19:00:18', NULL),
(161, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on January, 23, 2026 (7:02 PM - 8:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":97}', 1, 0, '2026-01-23 19:00:50', NULL),
(162, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on January, 23, 2026 (7:02 PM - 8:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":97}', 1, 0, '2026-01-23 19:00:50', NULL),
(163, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment with Maria Santos on January 26, 2026 (12:11 PM - 12:11 PM) has been cancelled due to: Unavoidable Circumstances', '../consultee_php/setappointment.php', '{\"reason\":\"Unavoidable Circumstances\",\"date\":\"2026-01-26\"}', 1, 0, '2026-01-24 00:45:59', NULL),
(164, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on January, 28, 2026 (2:42 PM - 3:42 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":98}', 1, 0, '2026-01-26 20:17:08', NULL),
(165, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on January, 28, 2026 (2:42 PM - 3:42 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":98}', 1, 0, '2026-01-26 20:17:08', NULL),
(166, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment with Maria Santos on January 28, 2026 (2:42 PM - 3:42 PM) has been cancelled due to: Weather or Natural Disaster', '../consultee_php/setappointment.php', '{\"reason\":\"Weather or Natural Disaster\",\"date\":\"2026-01-28\"}', 1, 0, '2026-01-26 20:28:41', NULL),
(167, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 6, 2026 (3:37 PM - 4:37 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":99}', 1, 0, '2026-02-04 14:38:02', NULL),
(168, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 6, 2026 (3:37 PM - 4:37 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":99}', 1, 0, '2026-02-04 14:38:02', NULL),
(169, 2, 7, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '../consultant_php/cancellation_requests.php', '{\"request_id\":8,\"appointment_id\":99}', 1, 0, '2026-02-04 14:38:32', NULL),
(170, 7, 2, 'appointment_cancelled', 'Your appointment was cancelled', 'Your appointment was cancelled by the consultant as requested.', '../consultee_php/my_appointments.php', '{\"appointment_id\":99}', 1, 0, '2026-02-04 14:39:15', NULL),
(171, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on February, 6, 2026 (3:37 PM - 4:37 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":100}', 1, 0, '2026-02-04 15:35:37', NULL),
(172, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Document Requests on February, 6, 2026 (3:37 PM - 4:37 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":100}', 1, 0, '2026-02-04 15:35:37', NULL),
(173, 2, 9, 'cancellation_requested', 'Cancellation request from consultee', 'A consultee requested to cancel an appointment. Click to review.', '../consultant_php/cancellation_requests.php', '{\"request_id\":9,\"appointment_id\":100}', 1, 0, '2026-02-04 15:35:46', NULL),
(174, 9, 2, 'reschedule_proposed', 'Reschedule proposal from your consultant', 'Your consultant proposed a new date/time for your appointment. Click to review.', '../consultee_php/reschedule_requests.php', '{\"request_id\":3}', 1, 0, '2026-02-04 15:47:22', NULL),
(175, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on February, 5, 2026 (5:02 PM - 6:02 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":101}', 1, 0, '2026-02-04 16:03:10', NULL),
(176, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on February, 5, 2026 (5:02 PM - 6:02 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":101}', 1, 0, '2026-02-04 16:03:10', NULL),
(177, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 5, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-05\"}', 1, 0, '2026-02-04 16:31:08', NULL),
(178, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 5, 2026 (6:33 PM - 7:33 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":102}', 1, 0, '2026-02-04 16:34:10', NULL),
(179, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 5, 2026 (6:33 PM - 7:33 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":102}', 1, 0, '2026-02-04 16:34:10', NULL),
(180, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 5, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":102}', 1, 0, '2026-02-04 16:35:45', NULL),
(181, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 5, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-05\"}', 1, 0, '2026-02-04 16:35:49', NULL),
(182, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 5, 2026 (9:41 PM - 10:41 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":103}', 1, 0, '2026-02-04 16:42:41', NULL),
(183, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 5, 2026 (9:41 PM - 10:41 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":103}', 1, 0, '2026-02-04 16:42:41', NULL);
INSERT INTO `notifications` (`id`, `user_id`, `actor_id`, `type`, `title`, `body`, `url`, `data`, `is_read`, `priority`, `created_at`, `expires_at`) VALUES
(184, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 5, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":103}', 1, 0, '2026-02-04 16:45:39', NULL),
(185, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 5, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-05\"}', 1, 0, '2026-02-04 16:45:43', NULL),
(186, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 5, 2026 (7:51 PM - 8:51 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":104}', 1, 0, '2026-02-05 11:16:42', NULL),
(187, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 5, 2026 (7:51 PM - 8:51 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":104}', 1, 0, '2026-02-05 11:16:42', NULL),
(188, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 11, 2026 (8:08 PM - 9:08 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":105}', 1, 0, '2026-02-10 18:08:47', NULL),
(189, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 11, 2026 (8:08 PM - 9:08 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":105}', 1, 0, '2026-02-10 18:08:47', NULL),
(190, 2, 1, 'schedule_cancellation_rejected', 'Schedule Cancellation Request Rejected', 'Your request to cancel the schedule on February 11, 2026 was not approved because the reason provided was not strong enough.', 'schedule.php', '{\"schedule_date\":\"2026-02-11\"}', 1, 0, '2026-02-10 18:37:20', NULL),
(191, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 11, 2026 has been cancelled due to an administrator-approved request.', '../consultee_php/my_appointments.php', '{\"appointment_id\":105}', 1, 0, '2026-02-10 18:37:24', NULL),
(192, 2, 1, 'appointment_cancellation_approved', 'Appointment Cancellation Request Approved', 'Your request to cancel the appointment on February 11, 2026 has been approved by the administrator.', 'appointment.php', '{\"appointment_id\":105}', 1, 0, '2026-02-10 18:37:29', NULL),
(193, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 11, 2026 (7:46 AM - 8:46 AM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":106}', 0, 0, '2026-02-10 18:46:57', NULL),
(194, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 11, 2026 (7:46 AM - 8:46 AM).', '/consultant_php/appointment.php', '{\"appointment_id\":106}', 1, 0, '2026-02-10 18:46:57', NULL),
(195, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 11, 2026 has been cancelled due to an administrator-approved request.', '../consultee_php/my_appointments.php', '{\"appointment_id\":106}', 0, 0, '2026-02-10 18:47:36', NULL),
(196, 2, 1, 'appointment_cancellation_approved', 'Appointment Cancellation Request Approved', 'Your request to cancel the appointment on February 11, 2026 has been approved by the administrator.', 'appointment.php', '{\"appointment_id\":106}', 1, 0, '2026-02-10 18:47:40', NULL),
(197, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 11, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-11\"}', 1, 0, '2026-02-10 18:49:07', NULL),
(198, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 11, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-11\"}', 1, 0, '2026-02-10 18:59:55', NULL),
(199, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 11, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-11\"}', 1, 0, '2026-02-10 19:06:51', NULL),
(200, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 11, 2026 (7:07 PM - 8:07 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":107}', 0, 0, '2026-02-10 19:11:42', NULL),
(201, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 11, 2026 (7:07 PM - 8:07 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":107}', 1, 0, '2026-02-10 19:11:42', NULL),
(202, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 11, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":107}', 0, 0, '2026-02-10 19:14:14', NULL),
(203, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 11, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-11\"}', 1, 0, '2026-02-10 19:14:18', NULL),
(204, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 12, 2026 (12:00 PM - 1:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":108}', 0, 0, '2026-02-12 11:59:58', NULL),
(205, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 12, 2026 (12:00 PM - 1:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":108}', 1, 0, '2026-02-12 11:59:58', NULL),
(206, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 12, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":108}', 0, 0, '2026-02-12 22:51:05', NULL),
(207, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 12, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-12\"}', 0, 0, '2026-02-12 22:51:09', NULL),
(208, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 13, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-13\"}', 1, 0, '2026-02-12 22:52:21', NULL),
(209, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on February, 13, 2026 (10:52 PM - 11:52 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":109}', 0, 0, '2026-02-12 22:53:03', NULL),
(210, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on February, 13, 2026 (10:52 PM - 11:52 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":109}', 1, 0, '2026-02-12 22:53:03', NULL),
(211, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Document Requests on February 13, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":109}', 0, 0, '2026-02-12 22:53:28', NULL),
(212, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 13, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-13\"}', 1, 0, '2026-02-12 22:53:32', NULL),
(213, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 13, 2026 (10:56 PM - 11:56 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":110}', 0, 0, '2026-02-12 22:57:43', NULL),
(214, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 13, 2026 (10:56 PM - 11:56 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":110}', 1, 0, '2026-02-12 22:57:43', NULL),
(215, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 13, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":110}', 0, 0, '2026-02-12 22:58:15', NULL),
(216, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 13, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-13\"}', 1, 0, '2026-02-12 22:58:20', NULL),
(217, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 13, 2026 (11:00 PM - 12:00 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":111}', 0, 0, '2026-02-12 23:01:03', NULL),
(218, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 13, 2026 (11:00 PM - 12:00 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":111}', 1, 0, '2026-02-12 23:01:03', NULL),
(219, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 13, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":111}', 0, 0, '2026-02-12 23:01:21', NULL),
(220, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 13, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-13\"}', 1, 0, '2026-02-12 23:01:25', NULL),
(221, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 13, 2026 (11:03 PM - 12:03 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":112}', 0, 0, '2026-02-12 23:03:50', NULL),
(222, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 13, 2026 (11:03 PM - 12:03 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":112}', 1, 0, '2026-02-12 23:03:50', NULL),
(223, 7, 2, 'appointment_cancelled', 'Appointment Cancelled', 'Your appointment for Clearance Signing on February 13, 2026 has been cancelled due to a schedule cancellation approved by the administrator.', '../consultee_php/my_appointments.php', '{\"appointment_id\":112}', 0, 0, '2026-02-12 23:04:15', NULL),
(224, 2, 1, 'schedule_cancellation_approved', 'Schedule Cancellation Request Approved', 'Your request to cancel the schedule on February 13, 2026 has been approved by the administrator. The schedule and all associated appointments have been cancelled.', 'schedule.php', '{\"schedule_date\":\"2026-02-13\"}', 1, 0, '2026-02-12 23:04:19', NULL),
(225, 9, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on February, 14, 2026 (5:46 PM - 6:46 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":113}', 0, 0, '2026-02-12 23:17:31', NULL),
(226, 2, 9, 'appointment_booked', 'New appointment', 'John Lloyd has booked an appointment for Document Requests on February, 14, 2026 (5:46 PM - 6:46 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":113}', 1, 0, '2026-02-12 23:17:31', NULL),
(227, 2, 1, 'schedule_cancellation_rejected', 'Schedule Cancellation Request Rejected', 'Your request to cancel the schedule on February 18, 2026 was rejected by the administrator.', 'schedule.php', '{\"schedule_date\":\"2026-02-18\",\"rejection_reason\":\"asdas\"}', 1, 0, '2026-02-17 22:03:33', NULL),
(228, 2, 1, 'schedule_cancellation_rejected', 'Schedule Cancellation Request Rejected', 'Your request to cancel the schedule on February 18, 2026 was rejected by the administrator.', 'schedule.php', '{\"schedule_date\":\"2026-02-18\",\"rejection_reason\":\"sdfsdf\"}', 1, 0, '2026-02-17 22:09:51', NULL),
(229, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 21, 2026 (8:29 PM - 9:29 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":114}', 0, 0, '2026-02-18 20:31:35', NULL),
(230, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 21, 2026 (8:29 PM - 9:29 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":114}', 0, 0, '2026-02-18 20:31:35', NULL),
(231, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Clearance Signing with Maria Santos on February, 18, 2026 (10:01 PM - 11:01 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":115}', 0, 0, '2026-02-18 20:32:41', NULL),
(232, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Clearance Signing on February, 18, 2026 (10:01 PM - 11:01 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":115}', 0, 0, '2026-02-18 20:32:41', NULL),
(233, 7, 2, 'appointment_confirmed', 'Appointment confirmed', 'Your appointment for Document Requests with Maria Santos on February, 18, 2026 (8:35 PM - 9:30 PM) has been confirmed.', '/consultee_php/my_appointments.php', '{\"appointment_id\":116}', 0, 0, '2026-02-18 20:34:16', NULL),
(234, 2, 7, 'appointment_booked', 'New appointment', 'Jim Well has booked an appointment for Document Requests on February, 18, 2026 (8:35 PM - 9:30 PM).', '/consultant_php/appointment.php', '{\"appointment_id\":116}', 0, 0, '2026-02-18 20:34:16', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `offices`
--

CREATE TABLE `offices` (
  `office_id` int(11) NOT NULL,
  `office_name` varchar(200) NOT NULL,
  `description` text DEFAULT NULL,
  `location` varchar(200) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `offices`
--

INSERT INTO `offices` (`office_id`, `office_name`, `description`, `location`) VALUES
(1, 'Registrar Office', 'Handles student records and documents', 'Main Building'),
(2, 'IT Department', 'Technical support and system access', 'Tech Center'),
(3, 'Student Affairs Office', 'Student welfare and guidance', 'Admin Building');

-- --------------------------------------------------------

--
-- Table structure for table `password_resets`
--

CREATE TABLE `password_resets` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `token` varchar(128) NOT NULL,
  `expires` datetime NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `password_resets`
--

INSERT INTO `password_resets` (`id`, `user_id`, `token`, `expires`, `created_at`) VALUES
(2, 7, '7909bd2d5538f762f9e798e1110ee77e3161638805fd6b23', '2025-11-07 06:57:14', '2025-11-07 04:57:14'),
(3, 7, '6dd42c3c550481c992de52cf59f733ee6f636c83159102ff', '2025-11-07 07:09:10', '2025-11-07 05:09:10'),
(4, 7, '100dc07536b731e96b5b5524d13e6503e07a73a1ee375498', '2025-11-07 07:11:28', '2025-11-07 05:11:28'),
(5, 7, 'cc6aa0e18aef79fbe54d0c15f739e562c9e21768835613b9', '2025-11-07 07:11:37', '2025-11-07 05:11:37'),
(6, 7, 'f349fefd956da94051090dcd90104bd9f7d9f9a223dd90c7', '2025-11-08 15:47:01', '2025-11-08 13:47:01');

-- --------------------------------------------------------

--
-- Table structure for table `queue_email_log`
--

CREATE TABLE `queue_email_log` (
  `id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `consultee_id` int(11) NOT NULL,
  `queue_number` int(11) NOT NULL,
  `email_type` enum('first_in_queue','your_turn') NOT NULL,
  `sent_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `reschedule_requests`
--

CREATE TABLE `reschedule_requests` (
  `id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `proposer_id` int(11) NOT NULL,
  `proposed_date` date NOT NULL,
  `proposed_time_start` time NOT NULL,
  `proposed_time_end` time DEFAULT NULL,
  `reason` text DEFAULT NULL,
  `status` enum('pending','accepted','rejected') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reschedule_requests`
--

INSERT INTO `reschedule_requests` (`id`, `appointment_id`, `proposer_id`, `proposed_date`, `proposed_time_start`, `proposed_time_end`, `reason`, `status`, `created_at`, `updated_at`) VALUES
(1, 4, 2, '2025-11-09', '15:19:00', '16:19:00', '', 'accepted', '2025-11-08 06:19:08', '2025-11-08 06:19:18'),
(2, 67, 2, '2026-01-26', '12:11:00', '12:11:00', '', 'accepted', '2026-01-23 03:11:40', '2026-01-23 03:11:58'),
(3, 100, 2, '2026-02-14', '18:46:00', '19:47:00', 'pwede po ba', 'pending', '2026-02-04 07:47:22', '2026-02-04 07:47:22');

-- --------------------------------------------------------

--
-- Table structure for table `schedule_cancellation_requests`
--

CREATE TABLE `schedule_cancellation_requests` (
  `id` int(11) NOT NULL,
  `consultant_id` int(11) NOT NULL,
  `schedule_date` date NOT NULL,
  `brief_reason` varchar(255) NOT NULL,
  `detailed_explanation` text NOT NULL,
  `admin_rejection_reason` text DEFAULT NULL,
  `status` enum('pending','approved','rejected') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `schedule_cancellation_requests`
--

INSERT INTO `schedule_cancellation_requests` (`id`, `consultant_id`, `schedule_date`, `brief_reason`, `detailed_explanation`, `admin_rejection_reason`, `status`, `created_at`, `updated_at`) VALUES
(1, 2, '2026-02-05', 'ayuko na', 'please ayuko naaa', NULL, 'approved', '2026-02-04 08:25:51', '2026-02-04 08:27:54'),
(2, 2, '2026-02-05', 'Please tanggalin nyo na to', 'tangalin na please', NULL, 'approved', '2026-02-04 08:29:04', '2026-02-04 08:31:08'),
(3, 2, '2026-02-05', 'testing', 'testing', NULL, 'approved', '2026-02-04 08:35:13', '2026-02-04 08:35:45'),
(4, 2, '2026-02-05', 'Asas', 'ASASA', NULL, 'approved', '2026-02-04 08:43:21', '2026-02-04 08:45:39'),
(5, 2, '2026-02-05', 'ffd', 'dfdfs', NULL, 'rejected', '2026-02-04 10:12:25', '2026-02-10 10:32:57'),
(6, 2, '2026-02-11', 'sample2', 'sample2', NULL, 'rejected', '2026-02-10 10:32:14', '2026-02-10 10:32:46'),
(7, 2, '2026-02-11', 'sample3', 'sample3', NULL, 'rejected', '2026-02-10 10:33:57', '2026-02-10 10:37:20'),
(8, 2, '2026-02-11', 'sample6', 'sample6', NULL, 'approved', '2026-02-10 10:48:55', '2026-02-10 10:49:07'),
(9, 2, '2026-02-11', 'asdasd', 'asdasda', NULL, 'approved', '2026-02-10 10:59:11', '2026-02-10 10:59:55'),
(10, 2, '2026-02-11', 'zxc', 'zxc', NULL, 'approved', '2026-02-10 11:02:05', '2026-02-10 11:06:51'),
(11, 2, '2026-02-11', 'bcbvb', 'cbvvcb', NULL, 'approved', '2026-02-10 11:07:21', '2026-02-10 11:14:13'),
(12, 2, '2026-02-12', 'erw', 'rew', NULL, 'approved', '2026-02-12 14:50:51', '2026-02-12 14:51:05'),
(13, 2, '2026-02-13', 'asda', 'dasd', NULL, 'approved', '2026-02-12 14:51:58', '2026-02-12 14:52:21'),
(14, 2, '2026-02-13', 'ssa', 'dsa', NULL, 'approved', '2026-02-12 14:53:19', '2026-02-12 14:53:28'),
(15, 2, '2026-02-13', 'sdf', 'er', NULL, 'approved', '2026-02-12 14:58:09', '2026-02-12 14:58:15'),
(16, 2, '2026-02-13', 'sdf', 'fds', NULL, 'approved', '2026-02-12 15:01:15', '2026-02-12 15:01:21'),
(17, 2, '2026-02-13', 'asd', 'sd', NULL, 'approved', '2026-02-12 15:04:09', '2026-02-12 15:04:15'),
(18, 2, '2026-02-18', 'fdf', 'dfs', 'asdas', 'rejected', '2026-02-17 14:03:00', '2026-02-17 14:03:33'),
(19, 2, '2026-02-18', 'ijn', 'hhhi', 'sdfsdf', 'rejected', '2026-02-17 14:09:10', '2026-02-17 14:09:51');

-- --------------------------------------------------------

--
-- Table structure for table `services`
--

CREATE TABLE `services` (
  `offer_id` int(11) NOT NULL,
  `offer_name` varchar(100) NOT NULL,
  `offer_description` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `services`
--

INSERT INTO `services` (`offer_id`, `offer_name`, `offer_description`) VALUES
(1, 'Document Requests', 'Request for TOR, Good Moral, Certifications'),
(2, 'Clearance Signing', 'For school clearance processing'),
(3, 'Tech Support', 'IT system and login assistance'),
(4, 'ID Replacement', 'Lost or damaged ID re-issuance'),
(7, 'Tech', NULL),
(8, 'Taga Laba', NULL),
(9, 'asd', NULL),
(10, 'Taga tanggap ng donation', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `session_minutes`
--

CREATE TABLE `session_minutes` (
  `id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `consultant_id` int(11) NOT NULL,
  `minutes` text NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `session_minutes`
--

INSERT INTO `session_minutes` (`id`, `appointment_id`, `consultant_id`, `minutes`, `created_at`, `updated_at`) VALUES
(1, 37, 2, 'hello hello', '2025-11-07 14:29:01', NULL),
(2, 31, 2, 'asd', '2025-11-08 05:22:50', NULL),
(3, 41, 2, 'tapos', '2025-11-08 05:53:41', NULL),
(4, 46, 2, 'Done', '2025-11-10 02:37:08', NULL),
(5, 49, 2, 'Done', '2025-11-10 02:39:05', NULL),
(6, 50, 2, 'Done', '2025-11-10 02:41:50', NULL),
(7, 51, 2, 'Done', '2025-11-10 02:53:09', NULL),
(8, 52, 2, 'a', '2025-11-10 02:53:21', NULL),
(9, 53, 2, 'asd', '2025-11-10 02:58:11', NULL),
(10, 54, 2, 'a', '2025-11-10 02:58:30', NULL),
(11, 55, 2, 's', '2025-11-10 03:01:55', NULL),
(12, 56, 2, 'a', '2025-11-10 03:03:32', NULL),
(13, 57, 2, 'a', '2025-11-10 03:08:34', NULL),
(14, 58, 2, 'a', '2025-11-10 03:12:03', NULL),
(15, 59, 2, 'a', '2025-11-10 03:13:20', NULL),
(16, 60, 2, 'a', '2025-11-10 03:13:40', NULL),
(17, 61, 2, 'done', '2025-11-10 13:38:13', NULL),
(18, 62, 2, 'done', '2025-11-10 13:38:21', NULL),
(19, 63, 2, 'Done', '2025-11-10 13:38:28', NULL),
(20, 48, 2, 'Di na sila mahirapan magtype pag ano maglagay dito.\r\nDi ba astig.\r\nIto ang ano natin selling. Wow.', '2025-11-10 15:27:51', NULL),
(21, 64, 2, 'Tapos na ito.', '2025-11-11 07:53:12', NULL),
(22, 66, 2, 'Tapos na ito.', '2026-01-22 04:21:47', NULL),
(23, 78, 2, 'a', '2026-01-23 09:17:22', NULL),
(24, 79, 2, 'a', '2026-01-23 09:19:09', NULL),
(25, 80, 2, 'a', '2026-01-23 09:21:33', NULL),
(26, 81, 2, 'q', '2026-01-23 09:24:59', NULL),
(27, 82, 2, 'f', '2026-01-23 09:26:09', NULL),
(28, 83, 2, 'a', '2026-01-23 09:41:48', NULL),
(29, 84, 2, 'f', '2026-01-23 09:42:38', NULL),
(30, 85, 2, 'h', '2026-01-23 09:44:19', NULL),
(31, 86, 2, 'tu', '2026-01-23 10:00:26', '2026-01-23 10:00:30'),
(33, 87, 2, 'df', '2026-01-23 10:07:49', NULL),
(34, 88, 2, 's', '2026-01-23 10:13:38', NULL),
(35, 89, 2, 'we', '2026-01-23 10:14:27', NULL),
(36, 90, 2, 'rty', '2026-01-23 10:16:44', NULL),
(37, 91, 2, 'Hello. Hello hello.', '2026-01-23 10:32:27', NULL),
(38, 92, 2, 'eter', '2026-01-23 10:48:32', '2026-01-23 10:48:36'),
(40, 93, 2, 'et', '2026-01-23 10:48:42', NULL),
(41, 94, 2, 'rt', '2026-01-23 10:48:45', NULL),
(42, 95, 2, 'rre', '2026-01-23 10:53:06', NULL),
(43, 96, 2, 'a', '2026-01-23 11:19:05', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `session_recordings`
--

CREATE TABLE `session_recordings` (
  `id` int(11) NOT NULL,
  `appointment_id` int(11) NOT NULL,
  `consultant_id` int(11) NOT NULL,
  `file_path` varchar(255) NOT NULL,
  `mime_type` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `school_id` varchar(15) DEFAULT NULL,
  `email` varchar(150) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('consultee','consultant','admin') NOT NULL,
  `profile_picture` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `pending_email` varchar(150) DEFAULT NULL,
  `email_verification_code` varchar(64) DEFAULT NULL,
  `email_verification_expires` datetime DEFAULT NULL,
  `is_archived` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`user_id`, `first_name`, `last_name`, `school_id`, `email`, `password`, `role`, `profile_picture`, `created_at`, `pending_email`, `email_verification_code`, `email_verification_expires`, `is_archived`) VALUES
(1, 'Maria', 'Admin', 'admin', 'admin@example.com', '$2y$10$J6uni5tjB1UtY3mewvGYMOFL0qJRnnQ9.zXB85H9rpX9BWmWMjimK', 'admin', NULL, '2025-10-25 07:09:29', NULL, NULL, NULL, 0),
(2, 'Maria', 'Santos', '2020-01', 'maria.santos@example.com', '$2y$10$M51oFb5YoB4uaGCkwtVT1u0ZpBG33elk0Nk3TyRAbGBgiRQf5fQOC', 'consultant', 'assets/profiles/user_2_1769185025.png', '2025-10-25 07:09:29', NULL, NULL, NULL, 0),
(3, 'John', 'Reyes', 'MA24011234', 'john.reyes@example.com', 'consult123', 'consultant', NULL, '2025-10-25 07:09:29', NULL, NULL, NULL, 0),
(4, 'Joanna', 'Dela Cruz', 'MA23900010', 'joanna.dc@example.com', 'consultee123', 'consultee', NULL, '2025-10-25 07:09:29', NULL, NULL, NULL, 0),
(7, 'Jim Well', 'Diamante', 'MA22013217', 'jimwelldiamante@gmail.com', '$2y$10$SUlyRYX8oIp9bqiPGA9/febQFZ1IEbUNsAGlE6q0k61JMcMtXdoCa', 'consultee', 'assets/profiles/user_7_1762661665.jpg', '2025-10-25 08:03:09', NULL, NULL, NULL, 0),
(8, 'John Daniel', 'Sarmiento', 'MA22005678', 'jlcoria@gmail.com', '12345', 'consultee', NULL, '2025-10-25 11:33:15', NULL, NULL, NULL, 0),
(9, 'John Lloyd', 'Coria', 'MA21043210', 'jhimwhell017@gmail.com', '$2y$10$kyMORbqHTCOmNLQLJmkgLeZ.HKJKWwE0UvqF/UkGPN3YE9UppqdLG', 'consultee', NULL, '2025-10-25 13:03:33', NULL, NULL, NULL, 0),
(10, 'Jim', 'Diamante', 'MA20098765', 'jhim.kid@gmail.com', '$2y$10$FbAbkLSJ9pp26LOMA3LqoOZhdWB68OfYrEEB66pEL3XPXco6LOFiu', 'consultee', NULL, '2025-10-25 14:08:14', NULL, NULL, NULL, 0),
(11, 'Ana', 'Reyes', 'MA19500001', 'ananggreyes@gmail.com', '$2y$10$3mHxiD98Uu33cKjdbJzIGecZGlNgE3YETxoJKyDGOTYScM4ZQbnFy', 'consultee', NULL, '2025-11-04 13:31:45', NULL, NULL, NULL, 0);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`admin_id`);

--
-- Indexes for table `announcements`
--
ALTER TABLE `announcements`
  ADD PRIMARY KEY (`announcement_id`),
  ADD KEY `consultant_id` (`consultant_id`);

--
-- Indexes for table `announcement_targets`
--
ALTER TABLE `announcement_targets`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_target` (`announcement_id`,`year_level`,`course`,`section`);

--
-- Indexes for table `appointments`
--
ALTER TABLE `appointments`
  ADD PRIMARY KEY (`appointment_id`),
  ADD KEY `consultee_id` (`consultee_id`),
  ADD KEY `offer_id` (`offer_id`),
  ADD KEY `fk_appointment_availability` (`availability_id`);

--
-- Indexes for table `appointment_cancellation_requests`
--
ALTER TABLE `appointment_cancellation_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_consultant` (`consultant_id`),
  ADD KEY `idx_date` (`appointment_date`),
  ADD KEY `idx_appointment` (`appointment_id`);

--
-- Indexes for table `availability`
--
ALTER TABLE `availability`
  ADD PRIMARY KEY (`availability_id`),
  ADD KEY `consultant_id` (`consultant_id`);

--
-- Indexes for table `cancellation_requests`
--
ALTER TABLE `cancellation_requests`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `consultants`
--
ALTER TABLE `consultants`
  ADD PRIMARY KEY (`consultant_id`),
  ADD KEY `office_id` (`office_id`);

--
-- Indexes for table `consultant_actions`
--
ALTER TABLE `consultant_actions`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_consultant` (`consultant_id`),
  ADD KEY `idx_type` (`action_type`);

--
-- Indexes for table `consultant_services`
--
ALTER TABLE `consultant_services`
  ADD PRIMARY KEY (`consultant_id`,`offer_id`),
  ADD KEY `offer_id` (`offer_id`);

--
-- Indexes for table `consultees`
--
ALTER TABLE `consultees`
  ADD PRIMARY KEY (`consultee_id`),
  ADD KEY `idx_year_section_course` (`year_level`,`section`,`course`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`,`is_read`),
  ADD KEY `created_at` (`created_at`);

--
-- Indexes for table `offices`
--
ALTER TABLE `offices`
  ADD PRIMARY KEY (`office_id`);

--
-- Indexes for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`);

--
-- Indexes for table `queue_email_log`
--
ALTER TABLE `queue_email_log`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_email_sent` (`appointment_id`,`email_type`),
  ADD KEY `idx_appointment` (`appointment_id`),
  ADD KEY `idx_consultee` (`consultee_id`);

--
-- Indexes for table `reschedule_requests`
--
ALTER TABLE `reschedule_requests`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `schedule_cancellation_requests`
--
ALTER TABLE `schedule_cancellation_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_consultant` (`consultant_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_date` (`schedule_date`);

--
-- Indexes for table `services`
--
ALTER TABLE `services`
  ADD PRIMARY KEY (`offer_id`);

--
-- Indexes for table `session_minutes`
--
ALTER TABLE `session_minutes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uniq_appt` (`appointment_id`);

--
-- Indexes for table `session_recordings`
--
ALTER TABLE `session_recordings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `appt` (`appointment_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `announcements`
--
ALTER TABLE `announcements`
  MODIFY `announcement_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `announcement_targets`
--
ALTER TABLE `announcement_targets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `appointments`
--
ALTER TABLE `appointments`
  MODIFY `appointment_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=117;

--
-- AUTO_INCREMENT for table `appointment_cancellation_requests`
--
ALTER TABLE `appointment_cancellation_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `availability`
--
ALTER TABLE `availability`
  MODIFY `availability_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=105;

--
-- AUTO_INCREMENT for table `cancellation_requests`
--
ALTER TABLE `cancellation_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT for table `consultant_actions`
--
ALTER TABLE `consultant_actions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=74;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=235;

--
-- AUTO_INCREMENT for table `offices`
--
ALTER TABLE `offices`
  MODIFY `office_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `password_resets`
--
ALTER TABLE `password_resets`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `queue_email_log`
--
ALTER TABLE `queue_email_log`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `reschedule_requests`
--
ALTER TABLE `reschedule_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `schedule_cancellation_requests`
--
ALTER TABLE `schedule_cancellation_requests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=20;

--
-- AUTO_INCREMENT for table `services`
--
ALTER TABLE `services`
  MODIFY `offer_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=11;

--
-- AUTO_INCREMENT for table `session_minutes`
--
ALTER TABLE `session_minutes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=44;

--
-- AUTO_INCREMENT for table `session_recordings`
--
ALTER TABLE `session_recordings`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admins`
--
ALTER TABLE `admins`
  ADD CONSTRAINT `admins_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `announcements`
--
ALTER TABLE `announcements`
  ADD CONSTRAINT `announcements_ibfk_1` FOREIGN KEY (`consultant_id`) REFERENCES `consultants` (`consultant_id`) ON DELETE CASCADE;

--
-- Constraints for table `announcement_targets`
--
ALTER TABLE `announcement_targets`
  ADD CONSTRAINT `announcement_targets_ibfk_1` FOREIGN KEY (`announcement_id`) REFERENCES `announcements` (`announcement_id`) ON DELETE CASCADE;

--
-- Constraints for table `appointments`
--
ALTER TABLE `appointments`
  ADD CONSTRAINT `appointments_ibfk_1` FOREIGN KEY (`consultee_id`) REFERENCES `consultees` (`consultee_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `appointments_ibfk_4` FOREIGN KEY (`offer_id`) REFERENCES `services` (`offer_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_appointment_availability` FOREIGN KEY (`availability_id`) REFERENCES `availability` (`availability_id`) ON DELETE CASCADE;

--
-- Constraints for table `availability`
--
ALTER TABLE `availability`
  ADD CONSTRAINT `availability_ibfk_1` FOREIGN KEY (`consultant_id`) REFERENCES `consultants` (`consultant_id`) ON DELETE CASCADE;

--
-- Constraints for table `consultants`
--
ALTER TABLE `consultants`
  ADD CONSTRAINT `consultants_ibfk_1` FOREIGN KEY (`consultant_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `consultants_ibfk_2` FOREIGN KEY (`office_id`) REFERENCES `offices` (`office_id`) ON DELETE CASCADE;

--
-- Constraints for table `consultant_services`
--
ALTER TABLE `consultant_services`
  ADD CONSTRAINT `consultant_services_ibfk_1` FOREIGN KEY (`consultant_id`) REFERENCES `consultants` (`consultant_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `consultant_services_ibfk_2` FOREIGN KEY (`offer_id`) REFERENCES `services` (`offer_id`) ON DELETE CASCADE;

--
-- Constraints for table `consultees`
--
ALTER TABLE `consultees`
  ADD CONSTRAINT `consultees_ibfk_1` FOREIGN KEY (`consultee_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `password_resets`
--
ALTER TABLE `password_resets`
  ADD CONSTRAINT `password_resets_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
