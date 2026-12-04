# Telegram notifications

Sends new registrations, onboarding answers, payments, free package claims, support tickets, system issues and a daily report to a Telegram group.

## Setup

1. Apply `database/migrations/045_telegram.sql` to the database before (or together with) uploading the code. It only adds the `telegram_outbox` table. Health checks report the schema as not ready without it.
2. Make sure the notification cron runs every minute (nothing is sent without it):

   ```
   * * * * * /path/to/php /home/ACCOUNT/domains/DOMAIN/public_html/_app/jobs/process-notifications.php >> /home/ACCOUNT/regen-notifications.log 2>&1
   ```

   This job also sends queued email.
3. Add the bot to the Telegram group.
4. In Admin → System settings → Telegram (`/admin/telegram`), enter the bot token and group chat ID, switch notifications on and save. Saving asks for a fresh authenticator code when your last one is not recent.
5. Press **Send test message** and check the group.

Never put the bot token in the repository or in `.env.example`. It is saved encrypted in the database with the same protected key used for other admin secrets. If it leaks, revoke it in BotFather and save the new one.

## Controls

- Switch each message type on or off. System issues can be limited to high and critical.
- Daily report time: 6:00 PM to 11:59 PM Malaysia time (default 11:55 PM).
- Quiet hours deliver messages without sound. System issues always ring.
- Email addresses are left out unless you turn them on.
- Send a test, send today's report now, send waiting messages, or retry failed ones.

## Behaviour and limits

- Only records created after a message type is switched on are sent.
- The daily report covers the day up to the moment it is sent. A report missed because the cron was down is sent on the next run.
- System issues are Security monitor records, grouped to avoid repeats. If the database or the cron is down, nothing can be sent.
- General feedback appears only as a figure in the daily report.
- Messages are in English.
- Names and onboarding answers are copied to Telegram. Everyone in the group can read them, and deleting an account in Kerjayaku does not delete those messages. Check that the privacy notice covers this.
- A failed message is retried with increasing delays, up to 6 attempts.

## Test

```
php scripts/check-telegram.php
php scripts/check-telegram.php --integration
```

The integration run uses a disposable local database and a fake Telegram transport.
