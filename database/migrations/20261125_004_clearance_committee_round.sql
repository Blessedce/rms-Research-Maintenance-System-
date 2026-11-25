-- Voting round per application. When an applicant resubmits after revisions
-- the round goes up by one, so earlier committee votes no longer count
-- (they stay in clearance_committee_votes for the record).
ALTER TABLE ethical_clearances
  ADD COLUMN committee_round int NOT NULL DEFAULT 1;
