-- New role: Ethics Committee member. Gives access to Ethics Review (approve,
-- reject, request revisions), the applicants' documents and the committee
-- notifications, without full admin rights. Assign it in Users -> Edit Roles.
INSERT INTO roles (name, description, level)
SELECT 'ethics_committee',
       'Ethics Committee member: reviews and decides ethical clearance applications',
       1
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM roles WHERE name = 'ethics_committee');
