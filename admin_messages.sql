CREATE TABLE IF NOT EXISTS `admin_messages` (
  `id` int(11) NOT NULL auto_increment,
  `recipientEmail` varchar(100) NOT NULL,
  `subject` varchar(150) NOT NULL,
  `messageBody` varchar(500) NOT NULL,
  `isRead` tinyint(1) NOT NULL default '0',
  `sentDate` timestamp NOT NULL default CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `recipientEmail` (`recipientEmail`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8;