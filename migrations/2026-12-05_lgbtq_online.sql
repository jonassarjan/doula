-- Adds "LGBTQIA+ affirming" and "Online sessions available" to doulas.
ALTER TABLE `doulas`
    ADD COLUMN `lgbtq_affirming` ENUM('yes','no','not_specified') NOT NULL DEFAULT 'not_specified' AFTER `is_pending`,
    ADD COLUMN `online_sessions` TINYINT(1) NOT NULL DEFAULT 0 AFTER `lgbtq_affirming`;
