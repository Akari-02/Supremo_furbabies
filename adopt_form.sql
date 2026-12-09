-- =====================================================================
-- TABLE: petadoption_form   DATABASE: db_supremo
-- Used by: adoptform.php, admin_adoptionform.php (INSERT), adminprofile.php
--          (approve/decline), profile.php, nav_profile.php, admin_accounts.php,
--          admin_ourfurbabies.php
-- WARNING: DROP TABLE replaces the table with the row below (your Dec 06, 2026 dump).
-- Changes vs your dump:
--   * adoptSupremo  enum(...)  -> varchar(100)  (the form saves several ticked boxes as "Friends,Website")
--   * whyAdopt      enum(...)  -> varchar(200)  (same, "Spouse,Parents,...")
--   * socialMedia   varchar(100) -> varchar(255) (adoptform.php accepts up to 255)
--   * createdAt column added (adminprofile.php shows it when it exists)
--   * KEY on petToAdopt and emailAddress (used by every JOIN / WHERE)
--   * charset latin1 -> utf8
-- Replaces adopt_form.sql (petadoption part) and adopt_setup.sql.
-- =====================================================================

DROP TABLE IF EXISTS `petadoption_form`;

CREATE TABLE `petadoption_form` (
  `petAdoption_Form` int(11) NOT NULL auto_increment,
  `petToAdopt` varchar(20) NOT NULL,
  `firstName` varchar(100) NOT NULL,
  `lastName` varchar(100) NOT NULL,
  `phoneNumber` varchar(11) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `residence` varchar(500) NOT NULL,
  `occupation` varchar(500) default NULL,
  `birthDate` date NOT NULL,
  `businessName` varchar(500) NOT NULL,
  `socialMedia` varchar(255) NOT NULL,
  `status` enum('Single','Married','others') NOT NULL,
  `adoptSupremo` varchar(100) NOT NULL,
  `historyPets` enum('Yes','No') NOT NULL,
  `petType` enum('Cat','Dog','Both','Not Decided') NOT NULL,
  `shelterAnimal` enum('Yes','No') NOT NULL,
  `petDescription` varchar(5000) NOT NULL,
  `houseMoving` varchar(5000) NOT NULL,
  `whyAdopt` varchar(200) NOT NULL,
  `allergy` enum('Yes','No') NOT NULL,
  `requestStatus` enum('Pending','Approved','Declined') NOT NULL default 'Pending',
  `adminMessage` varchar(500) default NULL,
  `decidedDate` datetime default NULL,
  `userSeen` tinyint(1) NOT NULL default '1',
  `createdAt` timestamp NOT NULL default CURRENT_TIMESTAMP,
  `relistedDate` datetime default NULL,
  PRIMARY KEY (`petAdoption_Form`),
  KEY `petToAdopt` (`petToAdopt`),
  KEY `emailAddress` (`emailAddress`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=3;

-- createdAt is left out on purpose so it takes the time of this import.
INSERT INTO `petadoption_form` (`petAdoption_Form`, `petToAdopt`, `firstName`, `lastName`, `phoneNumber`, `emailAddress`, `residence`, `occupation`, `birthDate`, `businessName`, `socialMedia`, `status`, `adoptSupremo`, `historyPets`, `petType`, `shelterAnimal`, `petDescription`, `houseMoving`, `whyAdopt`, `allergy`, `requestStatus`, `adminMessage`, `decidedDate`, `userSeen`) VALUES
(2, 'Musubi', 'Carla', 'Elopre', '01234567891', 'carlamariejuncoelopre@gmail.com', 'Home', 'Student', '2005-10-02', 'InnovativeNewMinds.xyz', 'https://www.INM.Corp.com', 'Single', 'Social Media', 'No', 'Cat', 'Yes', 'nice', 'It comes with me', 'Living Alone', 'No', 'Approved', 'Congratulations! Your adoption request for Musubi has been approved. Welcome to the Supremo Furbabies family!', '2026-12-06 14:25:39', 0);