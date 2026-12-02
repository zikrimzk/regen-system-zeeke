-- The original seed named the old working title. Replace only the untouched default so admin-edited messages are kept.
UPDATE app_settings
SET setting_value = 'Kerjayaku is undergoing scheduled maintenance. Please try again shortly.'
WHERE setting_key = 'maintenance_message'
  AND setting_value = 'ReGen is undergoing scheduled maintenance. Please try again shortly.';
