-- Suspend the built-in 'admin' account (id 1) IF it still uses the publicly
-- known framework default password hash (password = "password").
-- If someone has already changed that password, this does nothing.
UPDATE users
   SET status = 'suspended'
 WHERE id = 1
   AND username = 'admin'
   AND password = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';
