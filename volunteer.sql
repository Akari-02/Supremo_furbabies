-- =====================================================================
-- TABLE: volunteerregistration   DATABASE: db_supremo
-- Used by: getinvolved.php, admin_getinvolved.php (INSERT),
--          admin_volunteers.php, adminprofile.php (accept/decline)
-- WARNING: DROP TABLE replaces the table with the row below (your Dec 06, 2026 dump).
-- Your dump already matched the code. Kept as is.
-- Changes: charset latin1 -> utf8.
-- `prefferedTask` and `ExperienceWithAnimals` keep their exact spelling/case
-- (the PHP uses them like that). No earlier .sql file existed for this table.
-- =====================================================================

DROP TABLE IF EXISTS `volunteerregistration`;

CREATE TABLE `volunteerregistration` (
  `volunteerRegistration_Num` int(11) NOT NULL auto_increment,
  `fullName` varchar(100) NOT NULL,
  `firstName` varchar(100) NOT NULL,
  `lastName` varchar(100) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `phoneNumber` varchar(11) NOT NULL,
  `whyJoin` varchar(5000) NOT NULL,
  `availability` varchar(100) NOT NULL,
  `prefferedTask` varchar(100) NOT NULL,
  `ExperienceWithAnimals` varchar(1000) default NULL,
  `emergencyContact` varchar(11) NOT NULL,
  `createdAt` timestamp NOT NULL default CURRENT_TIMESTAMP,
  `requestStatus` varchar(20) NOT NULL default 'Pending',
  `adminMessage` varchar(500) default NULL,
  `decidedDate` datetime default NULL,
  PRIMARY KEY (`volunteerRegistration_Num`),
  UNIQUE KEY `emailAddress` (`emailAddress`,`phoneNumber`,`emergencyContact`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=2;

-- createdAt: your dump had 0000-00-00 00:00:00 (invalid date), so it is left out
-- and takes the time of this import.
INSERT INTO `volunteerregistration` (`volunteerRegistration_Num`, `fullName`, `firstName`, `lastName`, `emailAddress`, `phoneNumber`, `whyJoin`, `availability`, `prefferedTask`, `ExperienceWithAnimals`, `emergencyContact`, `requestStatus`, `adminMessage`, `decidedDate`) VALUES
(1, 'Carla Elopre', 'Carla', 'Elopre', 'cjelopre5174val@student.fatima.edu.ph', '01250005174', 'to help', '3 days a week', 'feeding', 'sufficint', '01250005174', 'Approved', 'Thank you for volunteering! Your registration has been accepted. Welcome to the Supremo Furbabies team!', '2026-12-05 21:30:06');