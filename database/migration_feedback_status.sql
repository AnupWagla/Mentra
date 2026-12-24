-- ============================================================
-- Mentra — Fix feedback.status enum (bug fix)
-- The feedback form offers Under Review / Revision Required /
-- Approved / Rejected, but the column only allowed
-- Revision Required / Approved, causing insert errors.
-- Run once in phpMyAdmin (SQL tab) on the `mentra` database.
-- ============================================================

ALTER TABLE `feedback`
  MODIFY `status` ENUM('Submitted','Under Review','Revision Required','Approved','Rejected')
  DEFAULT 'Revision Required';
