-- Rebrand the three exact legacy catalog labels. This can be run again safely.
-- Order snapshots retain the package name displayed when the customer paid.
UPDATE token_packages
SET name = REPLACE(name, 'ReGen ', 'Kerjayaku '), version = version + 1
WHERE BINARY name IN ('ReGen 20', 'ReGen 50', 'ReGen 90');
