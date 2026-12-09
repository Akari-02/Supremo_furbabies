-- =====================================================================
-- TABLE: sponsorregistration   DATABASE: db_supremo
-- Used by: getinvolved.php, admin_getinvolved.php (INSERT),
--          admin_sponsors.php, adminprofile.php (accept/decline)
-- WARNING: DROP TABLE replaces the table with the row below (your Dec 06, 2026 dump).
-- Your dump already has the columns the code needs (createdAt, requestStatus,
-- adminMessage, decidedDate - adminprofile.php had added them). Kept as is.
-- Changes: charset latin1 -> utf8.
-- The misspelling `prefferedRescue` is kept ON PURPOSE (the PHP uses it).
-- Replaces sponsorRegistration.sql.
-- =====================================================================

DROP TABLE IF EXISTS `sponsorregistration`;

CREATE TABLE `sponsorregistration` (
  `sponsorRegistration_Num` int(11) NOT NULL auto_increment,
  `fullName` varchar(100) NOT NULL,
  `firstName` varchar(100) NOT NULL,
  `lastName` varchar(100) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `phoneNumber` varchar(11) NOT NULL,
  `whyJoin` varchar(5000) NOT NULL,
  `monthlySponsorship` decimal(10,2) default NULL,
  `donationMethod` varchar(100) NOT NULL,
  `prefferedRescue` varchar(100) default NULL,
  `companyName` varchar(100) default NULL,
  `createdAt` timestamp NOT NULL default CURRENT_TIMESTAMP,
  `requestStatus` varchar(20) NOT NULL default 'Pending',
  `adminMessage` varchar(500) default NULL,
  `decidedDate` datetime default NULL,
  PRIMARY KEY (`sponsorRegistration_Num`),
  UNIQUE KEY `emailAddress` (`emailAddress`,`phoneNumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=2;

-- createdAt: your dump had 0000-00-00 00:00:00 (invalid date), so it is left out
-- and takes the time of this import.
INSERT INTO `sponsorregistration` (`sponsorRegistration_Num`, `fullName`, `firstName`, `lastName`, `emailAddress`, `phoneNumber`, `whyJoin`, `monthlySponsorship`, `donationMethod`, `prefferedRescue`, `companyName`, `requestStatus`, `adminMessage`, `decidedDate`) VALUES
(1, 'carla elopre', 'carla', 'elopre', 'cjelopre5174val@student.fatima.edu.ph', '01250005174', 'to help', 5000.00, 'cash', 'cat', 'company.xyz', 'Pending', NULL, NULL);