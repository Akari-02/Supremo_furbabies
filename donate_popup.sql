-- =====================================================================
-- TABLE: donateus_pop-up    DATABASE: db_supremo
-- Used by: donate.php and every page that has the donate pop-up (home, aboutus,
--          faqs, latest, getinvolved, contactus, ourfurbabies, profile and the
--          admin_* copies), adminprofile.php (approve/decline, totals),
--          profile.php, admin_accounts.php
-- WARNING: DROP TABLE replaces the table with the rows below (your Dec 06, 2026 dump).
-- Your dump already matched the code. The odd spelling `donteus_pop-up_Num`
-- is kept ON PURPOSE: the PHP uses exactly that name.
-- Changes: KEY on emailAddress (profile pages filter by it), charset -> utf8.
-- donationLocation is not filled by any form; adminprofile.php detects it and
-- uses it for the "Location" filter, so it stays.
-- Replaces donate_popup.sql.
-- =====================================================================

DROP TABLE IF EXISTS `donateus_pop-up`;

CREATE TABLE `donateus_pop-up` (
  `donteus_pop-up_Num` int(11) NOT NULL auto_increment,
  `firstName` varchar(100) NOT NULL,
  `lastName` varchar(100) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `donationAmount` decimal(10,2) NOT NULL,
  `currency` varchar(3) NOT NULL,
  `customAmount` decimal(10,2) default NULL,
  `paymentMethod` enum('GCash','Bank','Cash') NOT NULL,
  `donationDate` date NOT NULL,
  `recurringID` int(11) default NULL,
  `status` enum('Pending','Approved','Declined') NOT NULL default 'Pending',
  `adminMessage` varchar(500) default NULL,
  `decidedDate` datetime default NULL,
  `userSeen` tinyint(1) NOT NULL default '1',
  `donationLocation` varchar(100) default NULL,
  PRIMARY KEY (`donteus_pop-up_Num`),
  KEY `emailAddress` (`emailAddress`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=4;

INSERT INTO `donateus_pop-up` (`donteus_pop-up_Num`, `firstName`, `lastName`, `emailAddress`, `donationAmount`, `currency`, `customAmount`, `paymentMethod`, `donationDate`, `recurringID`, `status`, `adminMessage`, `decidedDate`, `userSeen`, `donationLocation`) VALUES
(1, 'Carla', 'Elopre', 'cjelopre5174val@student.fatima.edu.ph', 30000.00, 'PHP', NULL, 'GCash', '2026-10-18', NULL, 'Pending', NULL, NULL, 1, NULL),
(2, 'Carla', 'Elopre', 'carlamariejuncoelopre@gmail.com', 30000.00, 'PHP', 30000.00, 'GCash', '2026-11-30', 2, 'Pending', NULL, NULL, 1, NULL),
(3, 'Carla', 'Elopre', 'cjelopre5174val@student.fatima.edu.ph', 10000.00, 'PHP', NULL, 'Bank', '2026-12-06', 3, 'Approved', 'Thank You', '2026-12-06 14:12:13', 0, NULL);