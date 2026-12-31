# SMS account recovery

Import `recovery_schema.sql` into `lending_system` on each deployment. The local database was updated during development.

Set these environment variables for the PHP/Apache process using your server's secret configuration, then restart Apache if needed.

- `TWILIO_ACCOUNT_SID`
- `TWILIO_AUTH_TOKEN`
- `TWILIO_FROM_NUMBER` (an SMS-enabled Twilio number in international format)

Use HTTPS in deployment. Do not commit credentials. Twilio charges for messages and trial accounts may only send to verified numbers.

Recovery matches international numbers stored with a `+` country code. Existing Bangladesh local numbers beginning with `0` are also supported. Other local formats need to be converted to international format in the account records.

After verification, the page displays the account ID and offers a password reset. Stored password hashes cannot be converted back to the original password. Codes expire after 10 minutes, with five verification attempts and three SMS requests per phone per 15 minutes.
