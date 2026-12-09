-- =====================================================================
-- TABLE: sign_up            DATABASE: db_supremo
-- Used by: login.php (sign-up), admin_accounts.php (Users list)
-- WARNING: DROP TABLE replaces the table with the rows below (your Dec 06, 2026 dump).
-- Changes vs your dump:
--   * password / re-password widened to varchar(255) (hash length can grow)
--   * charset latin1 -> utf8 (every page connects with utf8)
-- =====================================================================

DROP TABLE IF EXISTS `sign_up`;

CREATE TABLE `sign_up` (
  `sign_up_num` int(11) NOT NULL auto_increment,
  `fullName` varchar(100) NOT NULL,
  `userName` varchar(100) NOT NULL,
  `emailAddress` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `re-password` varchar(255) NOT NULL,
  `firstName` varchar(100) NOT NULL default '',
  `lastName` varchar(100) NOT NULL default '',
  PRIMARY KEY (`sign_up_num`),
  UNIQUE KEY `emailAddress` (`emailAddress`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=8;

INSERT INTO `sign_up` (`sign_up_num`, `fullName`, `userName`, `emailAddress`, `password`, `re-password`, `firstName`, `lastName`) VALUES
(1, 'AKARI', 'Akari', 'carlamariejuncoelopre@gmail.com', '$26Y1GW.Ks5mY', '$26Y1GW.Ks5mY', 'AKARI', ''),
(2, 'test', 'test_', 'test@gmail.com', '$s$ffd3888b10347bb3$0e68490343754e6682c03c847955b19497c4e6069f01e7de328a9eb88496560c', '$s$ffd3888b10347bb3$0e68490343754e6682c03c847955b19497c4e6069f01e7de328a9eb88496560c', 'test', ''),
(3, 'Supremo Furbabies', 'Sup_Furbabies', 'sup_furbabies@gmail.com', '$s$a03332df6a8d0312$7249464e5fa05d280ea1f2704e45c3cd0d3497ca00af279a2439e8b32d0c1037', '$s$a03332df6a8d0312$7249464e5fa05d280ea1f2704e45c3cd0d3497ca00af279a2439e8b32d0c1037', 'Supremo', 'Furbabies'),
(5, 'Xavier_Realm', 'xavier', 'xavier@gmail.com', '$s$b98f24b07949ca60$9298019c19a9d788f01bf55d6b534cfb0983055b8999a999cc9b6fbe09242b0d', '$s$b98f24b07949ca60$9298019c19a9d788f01bf55d6b534cfb0983055b8999a999cc9b6fbe09242b0d', 'Xavier_Realm', ''),
(6, 'Carla Elopre', 'Carla_Elopre', 'cjelopre5174val@student.fatima.edu.ph', '$s$e23bf93687bb5d1b$42ea15ea8c00f0ba1a27c8be735ae3111961af109a29485b8ac64eabfdc69e3c', '$s$e23bf93687bb5d1b$42ea15ea8c00f0ba1a27c8be735ae3111961af109a29485b8ac64eabfdc69e3c', 'Carla', 'Elopre'),
(7, 'Carla Junco', 'Carla_Junco', 'carlaJ@gmail.com', '$s$dc2184e6b4b2adbb$bb0f92f865d018daab91694ce58ae8f988325e0c3795565851b756840b2d6873', '$s$dc2184e6b4b2adbb$bb0f92f865d018daab91694ce58ae8f988325e0c3795565851b756840b2d6873', 'Carla', 'Junco');