-- =====================================================================
-- TABLE: jobapplication     DATABASE: db_supremo
-- Used by: getinvolved.php, admin_getinvolved.php (INSERT),
--          admin_job_applications.php, adminprofile.php (accept/decline)
-- WARNING: DROP TABLE replaces the table with the row below (your Dec 06, 2026 dump).
-- Your dump already has createdAt / requestStatus / adminMessage / decidedDate,
-- so the ALTER commands in the old jobApplication.sql are no longer needed.
-- Changes: charset latin1 -> utf8.
-- Kept exactly: id column is `jobApplication_num` (lowercase n) because that is
-- what adminprofile.php uses; `relevantExperiece` and `prefferedPosition` keep
-- their spelling because the PHP uses them like that.
-- !! admin_job_applications.php (line 50) reads $row['jobApplication_Num'] with a
-- capital N, so its "Application No." cell comes out empty. Change it to
-- $row['jobApplication_num'] (see the chat reply).
-- Replaces jobApplication.sql.
-- =====================================================================

DROP TABLE IF EXISTS `jobapplication`;

CREATE TABLE `jobapplication` (
  `jobApplication_num` int(11) NOT NULL auto_increment,
  `fullName` varchar(100) NOT NULL,
  `firstName` varchar(100) NOT NULL,
  `lastName` varchar(100) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `phoneNumber` varchar(11) NOT NULL,
  `whyJoin` varchar(5000) NOT NULL,
  `relevantExperiece` varchar(1000) NOT NULL,
  `prefferedPosition` varchar(100) NOT NULL,
  `workSchedule` varchar(100) default NULL,
  `previousWorkExperience` varchar(1000) default NULL,
  `createdAt` timestamp NOT NULL default CURRENT_TIMESTAMP,
  `requestStatus` varchar(20) NOT NULL default 'Pending',
  `adminMessage` varchar(500) default NULL,
  `decidedDate` datetime default NULL,
  PRIMARY KEY (`jobApplication_num`),
  UNIQUE KEY `emailAddress` (`emailAddress`,`phoneNumber`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=3;

-- createdAt: your dump had 0000-00-00 00:00:00 (invalid date), so it is left out
-- and takes the time of this import.
INSERT INTO `jobapplication` (`jobApplication_num`, `fullName`, `firstName`, `lastName`, `emailAddress`, `phoneNumber`, `whyJoin`, `relevantExperiece`, `prefferedPosition`, `workSchedule`, `previousWorkExperience`, `requestStatus`, `adminMessage`, `decidedDate`) VALUES
(2, 'Akarii Yuuki', 'Akarii', 'Yuuki', 'akari@gmail.com', '12345678900', '.', 'had been a pet owner of stray animals for years.', '.', 'part time', 'none', 'Pending', NULL, NULL);