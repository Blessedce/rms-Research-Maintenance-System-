-- Keep the audit trail when a user is deleted (was ON DELETE CASCADE, which
-- erased every log entry for that user), and allow log rows with no user.
ALTER TABLE audit_logs DROP FOREIGN KEY audit_logs_ibfk_1;
ALTER TABLE audit_logs MODIFY user_id int NULL;
ALTER TABLE audit_logs
  ADD CONSTRAINT audit_logs_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL;
