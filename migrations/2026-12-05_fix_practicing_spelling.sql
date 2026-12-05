-- Fix spelling: practising -> practicing in category names.
UPDATE `categories` SET `name` = REPLACE(`name`, 'practising', 'practicing') WHERE `name` LIKE '%practising%';
