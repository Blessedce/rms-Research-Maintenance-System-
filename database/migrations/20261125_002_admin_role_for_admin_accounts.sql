-- From this release, "administrator" means "holds the admin role" on every
-- page (some pages used to accept user_type = 'admin' instead). Give the admin
-- role to every admin-type account that doesn't already have it, so nobody
-- loses access. Afterwards, removing the role in Edit User Roles removes admin.
INSERT INTO user_roles (user_id, role_id)
SELECT u.id, r.id
  FROM users u
  JOIN roles r ON r.name = 'admin'
 WHERE u.user_type = 'admin'
   AND NOT EXISTS (
       SELECT 1 FROM user_roles ur WHERE ur.user_id = u.id AND ur.role_id = r.id
   );
