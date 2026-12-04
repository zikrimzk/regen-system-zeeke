<?php
declare(strict_types=1);

namespace ReGen\Admin;

/**
 * What each recorded event means: its module, its outcome and a readable sentence in English and Malay.
 * {actor} and {target} are filled in by ActivityLog. Unknown events still display with a generated sentence.
 */
final class ActivityCatalogue
{
    public const MODULES = [
        'access' => ['Administrators and roles', 'Pentadbir dan peranan'],
        'sign_in' => ['Sign-in', 'Log masuk'],
        'account' => ['User accounts', 'Akaun pengguna'],
        'users' => ['User management', 'Pengurusan pengguna'],
        'documents' => ['Documents and templates', 'Dokumen dan templat'],
        'pricing' => ['Pricing and store', 'Harga dan kedai'],
        'campaigns' => ['Announcements', 'Pengumuman'],
        'support' => ['Support', 'Bantuan'],
        'feedback' => ['Feedback', 'Maklum balas'],
        'ai' => ['AI and Mochi', 'AI dan Mochi'],
        'system' => ['System settings', 'Tetapan sistem'],
        'email' => ['Email and notifications', 'E-mel dan pemberitahuan'],
        'security' => ['Security', 'Keselamatan'],
        'reports' => ['Reports and exports', 'Laporan dan eksport'],
        'other' => ['Other', 'Lain-lain'],
    ];

    public const RESULTS = ['success', 'denied', 'failed'];

    /** event => [module, result, English, Malay] */
    private const EVENTS = [
        // Administrators, roles and admin sign-in security
        'admin.login_success' => ['access', 'success', '{actor} signed in to administration', '{actor} log masuk ke pentadbiran'],
        'admin.login_failed' => ['access', 'denied', 'Administrator sign-in failed for {target}', 'Log masuk pentadbir gagal untuk {target}'],
        'admin.login_blocked' => ['access', 'denied', 'Sign-in to {target} was blocked', 'Log masuk ke {target} disekat'],
        'admin.logout' => ['access', 'success', '{actor} signed out of administration', '{actor} log keluar daripada pentadbiran'],
        'admin.account_locked' => ['access', 'denied', '{target} was locked after repeated failed attempts', '{target} dikunci selepas cubaan gagal berulang'],
        'admin.two_factor_enabled' => ['access', 'success', '{actor} turned on two-factor sign-in', '{actor} mengaktifkan log masuk dua faktor'],
        'admin.two_factor_passed' => ['access', 'success', '{actor} entered a valid sign-in code', '{actor} memasukkan kod log masuk yang sah'],
        'admin.two_factor_failed' => ['access', 'denied', 'A wrong sign-in code was entered for {target}', 'Kod log masuk yang salah dimasukkan untuk {target}'],
        'admin.two_factor_reset' => ['access', 'success', '{actor} reset the authenticator for {target}', '{actor} menetapkan semula pengesah untuk {target}'],
        'admin.recovery_codes_regenerated' => ['access', 'success', '{actor} replaced their recovery codes', '{actor} menggantikan kod pemulihan mereka'],
        'admin.account_created' => ['access', 'success', '{actor} added administrator {target}', '{actor} menambah pentadbir {target}'],
        'admin.status_updated' => ['access', 'success', '{actor} changed the status of {target}', '{actor} mengubah status {target}'],
        'admin.permissions_updated' => ['access', 'success', '{actor} changed the access of {target}', '{actor} mengubah akses {target}'],
        'admin.access_assigned' => ['access', 'success', '{actor} set the role and access of {target}', '{actor} menetapkan peranan dan akses {target}'],
        'admin.networks_updated' => ['access', 'success', '{actor} changed the network restriction of {target}', '{actor} mengubah sekatan rangkaian {target}'],
        'admin.role_created' => ['access', 'success', '{actor} created role {target}', '{actor} mencipta peranan {target}'],
        'admin.role_updated' => ['access', 'success', '{actor} changed role {target}', '{actor} mengubah peranan {target}'],
        'admin.role_deleted' => ['access', 'success', '{actor} deleted role {target}', '{actor} memadam peranan {target}'],
        'admin.session_revoked' => ['access', 'success', '{actor} signed out a device of {target}', '{actor} melog keluar peranti {target}'],
        'admin.sessions_revoked' => ['access', 'success', '{actor} signed out devices of {target}', '{actor} melog keluar peranti {target}'],
        'admin.password_changed' => ['access', 'success', '{actor} changed their password', '{actor} menukar kata laluan mereka'],
        'admin.profile_updated' => ['access', 'success', '{actor} updated their profile', '{actor} mengemas kini profil mereka'],
        'admin.notification_preferences_updated' => ['access', 'success', '{actor} changed their alert preferences', '{actor} mengubah pilihan amaran mereka'],
        'admin.bootstrap_access_updated' => ['access', 'success', '{actor} changed temporary shared access', '{actor} mengubah akses kongsi sementara'],

        // Candidate sign-in and account
        'auth.login_success' => ['sign_in', 'success', '{actor} signed in', '{actor} log masuk'],
        'auth.google_login_success' => ['sign_in', 'success', '{actor} signed in with Google', '{actor} log masuk dengan Google'],
        'auth.terms_accepted' => ['sign_in', 'success', '{actor} accepted the Terms of Use and Privacy Notice', '{actor} menerima Terma Penggunaan dan Notis Privasi'],
        'auth.login_failed' => ['sign_in', 'denied', 'A sign-in attempt failed', 'Cubaan log masuk gagal'],
        'auth.login_blocked' => ['sign_in', 'denied', 'A sign-in attempt was blocked', 'Cubaan log masuk disekat'],
        'auth.logout' => ['sign_in', 'success', '{actor} signed out', '{actor} log keluar'],
        'auth.email_verified' => ['sign_in', 'success', '{actor} verified their email address', '{actor} mengesahkan alamat e-mel mereka'],
        'auth.registration_accepted' => ['sign_in', 'success', 'A new account registered: {target}', 'Akaun baharu didaftarkan: {target}'],
        'auth.registration_email_failed' => ['sign_in', 'failed', 'The verification email to {target} could not be sent', 'E-mel pengesahan kepada {target} tidak dapat dihantar'],
        'auth.password_reset_completed' => ['sign_in', 'success', '{actor} reset their password', '{actor} menetapkan semula kata laluan mereka'],
        'profile.updated' => ['account', 'success', '{actor} updated their profile', '{actor} mengemas kini profil mereka'],
        'profile.password_changed' => ['account', 'success', '{actor} changed their password', '{actor} menukar kata laluan mereka'],
        'profile.email_changed' => ['account', 'success', '{actor} changed their email address', '{actor} menukar alamat e-mel mereka'],
        'profile.email_changed_delivery_failed' => ['account', 'failed', 'The confirmation email for {actor} could not be sent', 'E-mel pengesahan untuk {actor} tidak dapat dihantar'],
        'profile.google_linked' => ['account', 'success', '{actor} linked a Google account', '{actor} memautkan akaun Google'],
        'profile.notification_preferences_updated' => ['account', 'success', '{actor} changed their notification preferences', '{actor} mengubah pilihan pemberitahuan mereka'],
        'profile.session_revoked' => ['account', 'success', '{actor} signed out one of their devices', '{actor} melog keluar salah satu peranti mereka'],
        'profile.session_history_cleared' => ['account', 'success', '{actor} cleared their device history', '{actor} mengosongkan sejarah peranti mereka'],
        'profile.account_deleted' => ['account', 'success', '{actor} deleted their account', '{actor} memadam akaun mereka'],

        // User management by administrators
        'admin.user_created' => ['users', 'success', '{actor} created user {target}', '{actor} mencipta pengguna {target}'],
        'admin.user_updated' => ['users', 'success', '{actor} updated user {target}', '{actor} mengemas kini pengguna {target}'],
        'admin.user_deleted' => ['users', 'success', '{actor} permanently deleted user {target}', '{actor} memadam pengguna {target} secara kekal'],
        'admin.user_quota_reset' => ['users', 'success', '{actor} reset the AI allowance of {target}', '{actor} menetapkan semula elaun AI {target}'],
        'admin.user_sessions_revoked' => ['users', 'success', '{actor} signed out every device of {target}', '{actor} melog keluar semua peranti {target}'],
        'admin.user_session_revoked' => ['users', 'success', '{actor} signed out a device of {target}', '{actor} melog keluar satu peranti {target}'],
        'admin.all_user_sessions_revoked' => ['users', 'success', '{actor} signed out every user on every device', '{actor} melog keluar semua pengguna di semua peranti'],
        'admin.user_data_exported' => ['users', 'success', '{actor} exported the data of {target}', '{actor} mengeksport data {target}'],
        'admin.verification_resent' => ['users', 'success', '{actor} resent the verification email to {target}', '{actor} menghantar semula e-mel pengesahan kepada {target}'],
        'admin.password_reset_requested' => ['users', 'success', '{actor} sent a password reset link to {target}', '{actor} menghantar pautan set semula kata laluan kepada {target}'],
        'admin.bonus_adjusted' => ['users', 'success', '{actor} adjusted the bonus Coin of {target}', '{actor} melaraskan Coin bonus {target}'],
        'admin.account_package_add' => ['users', 'success', '{actor} gave a package to {target}', '{actor} memberikan pakej kepada {target}'],
        'admin.account_package_adjust' => ['users', 'success', '{actor} adjusted a package of {target}', '{actor} melaraskan pakej {target}'],
        'admin.account_package_replace' => ['users', 'success', '{actor} replaced a package of {target}', '{actor} menggantikan pakej {target}'],
        'admin.account_package_revoke' => ['users', 'success', '{actor} revoked a package of {target}', '{actor} membatalkan pakej {target}'],
        'admin.package_granted' => ['users', 'success', '{actor} granted a package to {target}', '{actor} memberikan pakej kepada {target}'],
        'admin.documents_restored' => ['users', 'success', '{actor} restored documents for {target}', '{actor} memulihkan dokumen untuk {target}'],
        'admin.recovery_created' => ['users', 'success', '{actor} created a recovery point for {target}', '{actor} mencipta titik pemulihan untuk {target}'],
        'admin.recovery_inspected' => ['users', 'success', '{actor} opened recovery point {target}', '{actor} membuka titik pemulihan {target}'],
        'admin.user_tags_updated' => ['users', 'success', '{actor} changed the tags of {target}', '{actor} mengubah tag {target}'],
        'admin.user_note_added' => ['users', 'success', '{actor} added a note to {target}', '{actor} menambah nota pada {target}'],
        'admin.user_note_updated' => ['users', 'success', '{actor} edited a note on {target}', '{actor} menyunting nota pada {target}'],
        'admin.user_note_deleted' => ['users', 'success', '{actor} removed a note from {target}', '{actor} membuang nota daripada {target}'],
        'admin.segment_created' => ['users', 'success', '{actor} created segment {target}', '{actor} mencipta segmen {target}'],
        'admin.segment_updated' => ['users', 'success', '{actor} changed segment {target}', '{actor} mengubah segmen {target}'],
        'admin.segment_deleted' => ['users', 'success', '{actor} deleted segment {target}', '{actor} memadam segmen {target}'],
        'admin.users_exported' => ['reports', 'success', '{actor} exported a list of users', '{actor} mengeksport senarai pengguna'],
        'admin.cover_letter_viewed' => ['users', 'success', '{actor} opened a private cover letter ({target})', '{actor} membuka surat iringan peribadi ({target})'],
        'admin.resume_viewed' => ['users', 'success', '{actor} opened a private resume ({target})', '{actor} membuka resume peribadi ({target})'],

        // Documents and templates
        'user.template_selected' => ['documents', 'success', '{actor} chose template {target}', '{actor} memilih templat {target}'],
        'package.template_unlocked' => ['documents', 'success', '{actor} unlocked template {target}', '{actor} membuka kunci templat {target}'],
        'admin.template_updated' => ['documents', 'success', '{actor} changed template {target}', '{actor} mengubah templat {target}'],

        // Pricing and store
        'admin.token_package_saved' => ['pricing', 'success', '{actor} saved package {target}', '{actor} menyimpan pakej {target}'],
        'admin.feature_price_updated' => ['pricing', 'success', '{actor} changed the price of {target}', '{actor} mengubah harga {target}'],
        'admin.store_settings_updated' => ['pricing', 'success', '{actor} changed store settings', '{actor} mengubah tetapan kedai'],
        'admin.package_distribution_updated' => ['pricing', 'success', '{actor} changed where package {target} is offered', '{actor} mengubah tempat pakej {target} ditawarkan'],
        'admin.package_offer_copy_updated' => ['pricing', 'success', '{actor} changed the offer text of {target}', '{actor} mengubah teks tawaran {target}'],
        'admin.template_price_updated' => ['pricing', 'success', '{actor} changed the price of design {target}', '{actor} mengubah harga reka bentuk {target}'],
        'admin.promotion_created' => ['pricing', 'success', '{actor} created promotion {target}', '{actor} mencipta promosi {target}'],
        'admin.promotion_updated' => ['pricing', 'success', '{actor} changed promotion {target}', '{actor} mengubah promosi {target}'],
        'admin.price_schedule_created' => ['pricing', 'success', '{actor} scheduled price change {target}', '{actor} menjadualkan perubahan harga {target}'],
        'admin.price_schedule_cancelled' => ['pricing', 'success', '{actor} cancelled scheduled price change {target}', '{actor} membatalkan perubahan harga berjadual {target}'],
        'admin.price_schedule_applied' => ['pricing', 'success', 'Scheduled price change applied to package {target}', 'Perubahan harga berjadual digunakan pada pakej {target}'],
        'admin.price_schedule_failed' => ['pricing', 'failed', 'Scheduled price change {target} could not be applied', 'Perubahan harga berjadual {target} tidak dapat digunakan'],
        'admin.email_template_updated' => ['email', 'success', '{actor} changed the wording of email {target}', '{actor} mengubah kata-kata e-mel {target}'],
        'admin.email_template_reset' => ['email', 'success', '{actor} restored the built-in wording of email {target}', '{actor} memulihkan kata-kata asal e-mel {target}'],
        'admin.email_template_tested' => ['email', 'success', '{actor} sent a test of email {target} to themselves', '{actor} menghantar ujian e-mel {target} kepada diri sendiri'],
        'admin.broadcast_created' => ['email', 'success', '{actor} queued broadcast {target}', '{actor} menjadualkan siaran {target}'],
        'admin.broadcast_cancelled' => ['email', 'success', '{actor} cancelled broadcast {target}', '{actor} membatalkan siaran {target}'],
        'store.template_purchased' => ['pricing', 'success', '{actor} bought design {target} with Coin', '{actor} membeli reka bentuk {target} dengan Coin'],
        'admin.feature_access_given' => ['users', 'success', '{actor} gave feature access to {target}', '{actor} memberi akses ciri kepada {target}'],
        'admin.feature_blocked' => ['users', 'success', '{actor} turned off a feature for {target}', '{actor} menutup satu ciri untuk {target}'],
        'admin.feature_unblocked' => ['users', 'success', '{actor} turned a feature back on for {target}', '{actor} membuka semula satu ciri untuk {target}'],
        'store.feature_access_purchased' => ['pricing', 'success', '{actor} used Coin for {target}', '{actor} menggunakan Coin untuk {target}'],
        'store.feature_credit_refunded' => ['pricing', 'success', 'Coin for {target} was refunded to {actor}', 'Coin untuk {target} dipulangkan kepada {actor}'],
        'store.hitpay_payment_confirmed' => ['pricing', 'success', 'A payment was confirmed: {target}', 'Pembayaran disahkan: {target}'],
        'store.package_claimed' => ['pricing', 'success', '{actor} claimed package {target}', '{actor} menuntut pakej {target}'],
        'store.package_benefit_granted' => ['pricing', 'success', '{actor} received the benefits of {target}', '{actor} menerima manfaat {target}'],

        // Announcements
        'admin.campaign_saved' => ['campaigns', 'success', '{actor} saved announcement {target}', '{actor} menyimpan pengumuman {target}'],
        'campaign.reward_claimed' => ['campaigns', 'success', '{actor} claimed the reward of announcement {target}', '{actor} menuntut ganjaran pengumuman {target}'],
        'campaign.dismissed' => ['campaigns', 'success', '{actor} dismissed announcement {target}', '{actor} menutup pengumuman {target}'],

        // Support and feedback
        'support.ticket_created' => ['support', 'success', '{actor} opened {target}', '{actor} membuka {target}'],
        'support.ticket_changed' => ['support', 'success', '{actor} updated {target}', '{actor} mengemas kini {target}'],
        'support.ticket_updated' => ['support', 'success', '{actor} updated {target}', '{actor} mengemas kini {target}'],
        'support.ticket_reopened' => ['support', 'success', '{actor} reopened {target}', '{actor} membuka semula {target}'],
        'support.attachment_viewed' => ['support', 'success', '{actor} opened an attachment on {target}', '{actor} membuka lampiran pada {target}'],
        'admin.support_configuration_updated' => ['support', 'success', '{actor} changed support settings', '{actor} mengubah tetapan bantuan'],
        'admin.support_upload_limits_updated' => ['support', 'success', '{actor} changed support upload limits', '{actor} mengubah had muat naik bantuan'],
        'feedback.submitted' => ['feedback', 'success', '{actor} sent feedback ({target})', '{actor} menghantar maklum balas ({target})'],
        'admin.feedback_reviewed' => ['feedback', 'success', '{actor} reviewed {target}', '{actor} menyemak {target}'],
        'admin.feedback_policy_updated' => ['feedback', 'success', '{actor} changed feedback rewards', '{actor} mengubah ganjaran maklum balas'],

        // AI and Mochi
        'admin.ai_settings_updated' => ['ai', 'success', '{actor} changed AI settings', '{actor} mengubah tetapan AI'],
        'admin.mochi_settings_updated' => ['ai', 'success', '{actor} changed Mochi settings', '{actor} mengubah tetapan Mochi'],
        'admin.mochi_account_updated' => ['ai', 'success', '{actor} changed Mochi settings for {target}', '{actor} mengubah tetapan Mochi untuk {target}'],

        // System
        'admin.system_settings_updated' => ['system', 'success', '{actor} changed system settings', '{actor} mengubah tetapan sistem'],
        'admin.maintenance_updated' => ['system', 'success', '{actor} changed maintenance mode', '{actor} mengubah mod penyelenggaraan'],
        'admin.feature_updated' => ['system', 'success', '{actor} changed feature {target}', '{actor} mengubah ciri {target}'],
        'admin.feature_downtime_scheduled' => ['system', 'success', '{actor} scheduled downtime for {target}', '{actor} menjadualkan masa henti untuk {target}'],
        'admin.feature_downtime_ended' => ['system', 'success', '{actor} ended downtime for {target} early', '{actor} menamatkan masa henti untuk {target} lebih awal'],
        'admin.feature_downtime_cancelled' => ['system', 'success', '{actor} cancelled downtime for {target}', '{actor} membatalkan masa henti untuk {target}'],
        'admin.recovery_policy_updated' => ['system', 'success', '{actor} changed the recovery policy', '{actor} mengubah dasar pemulihan'],
        'admin.activity_retention_updated' => ['system', 'success', '{actor} changed how long activity is kept', '{actor} mengubah tempoh aktiviti disimpan'],

        'admin.onboarding_settings_updated' => ['system', 'success', '{actor} changed onboarding settings', '{actor} mengubah tetapan orientasi pengguna'],
        'admin.onboarding_question_saved' => ['system', 'success', '{actor} saved onboarding question {target}', '{actor} menyimpan soalan orientasi {target}'],
        'admin.telegram_settings_updated' => ['system', 'success', '{actor} changed Telegram notification settings', '{actor} mengubah tetapan pemberitahuan Telegram'],
        'admin.telegram_tested' => ['system', 'success', '{actor} sent a Telegram test message', '{actor} menghantar mesej ujian Telegram'],
        'admin.telegram_sent' => ['system', 'success', '{actor} sent Telegram messages from the settings page', '{actor} menghantar mesej Telegram daripada halaman tetapan'],
        'admin.onboarding_reordered' => ['system', 'success', '{actor} reordered onboarding questions', '{actor} menyusun semula soalan orientasi'],

        // Email and notifications
        'admin.mail_configuration_updated' => ['email', 'success', '{actor} changed the email sender settings', '{actor} mengubah tetapan penghantar e-mel'],
        'admin.email_delivery_tested' => ['email', 'success', '{actor} sent a test email', '{actor} menghantar e-mel ujian'],
        'admin.email_retry_queued' => ['email', 'success', '{actor} retried failed email {target}', '{actor} mencuba semula e-mel gagal {target}'],
        'admin.broadcast_queued' => ['email', 'success', '{actor} queued broadcast {target}', '{actor} memasukkan siaran {target} ke dalam baris gilir'],
        'admin.notification_policy_updated' => ['email', 'success', '{actor} changed the notification policy', '{actor} mengubah dasar pemberitahuan'],

        // Security
        'security.admin_permission_denied' => ['security', 'denied', '{actor} tried to use {target} without permission', '{actor} cuba menggunakan {target} tanpa kebenaran'],
        'security.admin_session_rejected' => ['security', 'denied', 'A session of {target} was ended by a security check', 'Sesi {target} ditamatkan oleh semakan keselamatan'],
        'security.csrf_rejected' => ['security', 'denied', 'A request without a valid form token was refused', 'Permintaan tanpa token borang yang sah ditolak'],
        'security.permission_reauthentication_failed' => ['security', 'denied', '{actor} entered a wrong password to confirm a change to {target}', '{actor} memasukkan kata laluan salah untuk mengesahkan perubahan pada {target}'],
        'security.admin_document_reauth_denied' => ['security', 'denied', '{actor} could not confirm a sensitive document action', '{actor} tidak dapat mengesahkan tindakan dokumen sensitif'],
        'admin.network_blocked' => ['security', 'success', '{actor} blocked a network', '{actor} menyekat satu rangkaian'],
        'admin.network_unblocked' => ['security', 'success', '{actor} unblocked a network', '{actor} membuka sekatan satu rangkaian'],
        'admin.live_updates_tested' => ['system', 'success', '{actor} tested live updates', '{actor} menguji kemas kini langsung'],
        'admin.incidents_checked' => ['security', 'success', '{actor} checked all open issues again', '{actor} menyemak semula semua isu terbuka'],
        'admin.incident_checked' => ['security', 'success', '{actor} checked {target} again', '{actor} menyemak semula {target}'],
        'admin.notification_worker_run' => ['email', 'success', '{actor} sent the waiting messages', '{actor} menghantar mesej yang menunggu'],
        'admin.incident_updated' => ['security', 'success', '{actor} updated {target}', '{actor} mengemas kini {target}'],

        // Reports
        'admin.report_exported' => ['reports', 'success', '{actor} exported the {target} report', '{actor} mengeksport laporan {target}'],
        'admin.activity_exported' => ['reports', 'success', '{actor} exported the activity log', '{actor} mengeksport log aktiviti'],
    ];

    /** Automatic per-request records. Kept separately from activity and not chained. */
    public static function isRequestTrail(string $event): bool
    {
        return (bool) preg_match('/^(?:admin|user|guest)\.(?:action_(?:completed|denied|failed)|request)$/D', $event);
    }

    /** @return array{module:string,result:string,en:string,ms:string,known:bool} */
    public static function describe(string $event): array
    {
        if (isset(self::EVENTS[$event])) {
            [$module, $result, $en, $ms] = self::EVENTS[$event];
            return ['module' => $module, 'result' => $result, 'en' => $en, 'ms' => $ms, 'known' => true];
        }
        if (self::isRequestTrail($event)) {
            $result = str_ends_with($event, 'failed') ? 'failed' : (str_ends_with($event, 'denied') ? 'denied' : 'success');
            return ['module' => 'other', 'result' => $result, 'en' => '{actor} called {target}', 'ms' => '{actor} memanggil {target}', 'known' => true];
        }
        $result = preg_match('/_(?:failed|error)$/', $event) ? 'failed' : (preg_match('/_(?:denied|rejected|blocked)$/', $event) ? 'denied' : 'success');
        $words = str_replace('_', ' ', (string) preg_replace('/^[a-z]+\./', '', $event));
        return ['module' => 'other', 'result' => $result, 'en' => '{actor}: ' . $words . ' ({target})', 'ms' => '{actor}: ' . $words . ' ({target})', 'known' => false];
    }

    /** @return list<string> events that belong to a module, for filtering */
    public static function eventsFor(string $module): array
    {
        return array_keys(array_filter(self::EVENTS, static fn(array $row): bool => $row[0] === $module));
    }

    /** @return list<string> events with a given outcome, for filtering */
    public static function eventsWithResult(string $result): array
    {
        return array_keys(array_filter(self::EVENTS, static fn(array $row): bool => $row[1] === $result));
    }

    /** @return list<string> */
    public static function knownEvents(): array
    {
        return array_keys(self::EVENTS);
    }
}
