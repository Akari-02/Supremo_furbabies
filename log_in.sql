-- =====================================================================
-- TABLE: log_in             DATABASE: db_supremo
-- Used by: login.php (normal user login + sign-up)
-- WARNING: DROP TABLE replaces the table with the rows below (your Dec 06, 2026 dump).
-- Changes vs your dump:
--   * password widened to varchar(255) (login.php itself asks for 255)
--   * charset latin1 -> utf8
-- Replaces the old log_in.sql (that one only had userName + password).
-- =====================================================================

DROP TABLE IF EXISTS `log_in`;

CREATE TABLE `log_in` (
  `log_in_num` int(11) NOT NULL auto_increment,
  `userName` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `fullName` varchar(100) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `firstName` varchar(100) NOT NULL default '',
  `lastName` varchar(100) NOT NULL default '',
  PRIMARY KEY (`log_in_num`),
  UNIQUE KEY `userName` (`userName`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=9;

INSERT INTO `log_in` (`log_in_num`, `userName`, `password`, `fullName`, `emailAddress`, `firstName`, `lastName`) VALUES
(1, 'Supremo_furrries', '$26Y1GW.Ks5mY', 'AKARI', 'Supremo_furrries@gmail.com', 'AKARI', ''),
(2, 'Akari', '$26Y1GW.Ks5mY', 'AKARI', 'carlamariejuncoelopre@gmail.com', 'AKARI', ''),
(3, 'test_', '$s$ffd3888b10347bb3$0e68490343754e6682c03c847955b19497c4e6069f01e7de328a9eb88496560c', 'test', 'test@gmail.com', 'test', ''),
(4, 'Sup_Furbabies', '$s$a03332df6a8d0312$7249464e5fa05d280ea1f2704e45c3cd0d3497ca00af279a2439e8b32d0c1037', 'Supremo Furbabies', 'sup_furbabies@gmail.com', 'Supremo', 'Furbabies'),
(6, 'xavier', '$s$b98f24b07949ca60$9298019c19a9d788f01bf55d6b534cfb0983055b8999a999cc9b6fbe09242b0d', 'Xavier_Realm', 'xavier@gmail.com', 'Xavier_Realm', ''),
(7, 'Carla_Elopre', '$s$e23bf93687bb5d1b$42ea15ea8c00f0ba1a27c8be735ae3111961af109a29485b8ac64eabfdc69e3c', 'Carla Elopre', 'cjelopre5174val@student.fatima.edu.ph', 'Carla', 'Elopre'),
(8, 'Carla_Junco', '$s$dc2184e6b4b2adbb$bb0f92f865d018daab91694ce58ae8f988325e0c3795565851b756840b2d6873', 'Carla Junco', 'carlaJ@gmail.com', 'Carla', 'Junco');