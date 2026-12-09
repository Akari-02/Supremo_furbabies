-- UPGRADE ONLY: for a database that already ran the OLD adopt_form.sql / adopt_setup.sql.
-- (The old files already added requestStatus, adminMessage, decidedDate, userSeen and the furbabies table.)
-- Fixes columns the form can't fill: multi-select answers are saved as comma lists, which an ENUM rejects.

ALTER TABLE `petadoption_form`
  MODIFY `adoptSupremo` varchar(100) NOT NULL,
  MODIFY `whyAdopt` varchar(200) NOT NULL,
  MODIFY `socialMedia` varchar(255) NOT NULL,
  MODIFY `petType` enum('Cat','Dog','Both','Not Decided') NOT NULL,
  MODIFY `userSeen` tinyint(1) NOT NULL default 0,
  ADD KEY `petToAdopt` (`petToAdopt`),
  ADD KEY `emailAddress` (`emailAddress`);

-- Decided requests start as unseen so the nav badge / notification box shows them once.
-- (User-side queries ignore Pending rows, so userSeen = 0 on pending requests is harmless.)
UPDATE `petadoption_form` SET `userSeen` = 0 WHERE `requestStatus` <> 'Pending';