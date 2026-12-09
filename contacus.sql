-- =====================================================================
-- TABLE: contactus          DATABASE: db_supremo
-- Used by: contactus.php, admin_contact_us.php (INSERT),
--          admin_messages.php (list), adminprofile.php (message count)
-- WARNING: DROP TABLE replaces the table with the rows below (your Dec 06, 2026 dump).
-- Changes vs your dump:
--   * phoneNumber varchar(11) -> varchar(20): the form accepts "+63 000 000 0000"
--     (up to 19 characters) so 11 would cut numbers off
--   * createdAt column added: admin_messages.php shows a date when it exists
--   * charset latin1 -> utf8
-- Kept: UNIQUE (phoneNumber, emailAddress). contactus.php expects it and shows
-- "A message with this phone number and email already exists." (so one person
-- can only send one message). Remove that line below if you want repeat messages.
-- Replaces contacus.sql.
-- =====================================================================

DROP TABLE IF EXISTS `contactus`;

CREATE TABLE `contactus` (
  `contactUs_num` int(11) NOT NULL auto_increment,
  `fullName` varchar(100) NOT NULL,
  `phoneNumber` varchar(20) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `contactUsMessage` varchar(500) NOT NULL,
  `createdAt` timestamp NOT NULL default CURRENT_TIMESTAMP,
  PRIMARY KEY (`contactUs_num`),
  UNIQUE KEY `phoneNumber` (`phoneNumber`,`emailAddress`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=3;

-- createdAt is left out on purpose so it takes the time of this import.
INSERT INTO `contactus` (`contactUs_num`, `fullName`, `phoneNumber`, `emailAddress`, `contactUsMessage`) VALUES
(1, 'Carla', '2345678', 'carlamariejuncoelopre@gmail.com', 'hello'),
(2, 'Akari', '01250005174', 'cjelopre5174val@student.fatima.edu.ph', 'hiii');