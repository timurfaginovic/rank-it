# Rank It project guidelines

Rank It is an IT 2001 Web Programming project. Players order five items in a daily challenge and earn 20 points for each correct position.

## Stack and folders

- `frontend/` is a responsive HTML, CSS and JavaScript single-page app. Keep the hash navigation and page rendering in `js/app.js`, the admin forms in `js/admin.js`, and API calls in the shared `js/rest-client.js`. `js/auth.js` manages the browser session.
- `backend/` uses PHP, FlightPHP, PDO and MySQL. Keep the flow Routes → Services → DAOs → MySQL.
- `docs/` contains the ERD and AI usage log. The SQL export is in `backend/database/`, and Swagger is in `backend/public/docs/`.

## Code and game rules

- Routes parse requests and send JSON. Services handle validation, ownership, scoring and transactions. DAOs hold SQL and use PDO prepared statements.
- Use camelCase for JavaScript and PHP methods, PascalCase for PHP classes, and snake_case for database columns and API fields. Prefer clear names and small functions. Render data safely with `textContent` or HTML escaping.
- Login issues a signed JWT that expires after one hour. Use FlightPHP middleware to verify the token and enforce roles. Public registration creates a regular user. Check ownership in the service layer and enforce admin access on the backend.
- Use UTC for challenge dates. Publish at most one challenge per date with five distinct items. Accept one completed attempt per player per challenge, save it and its answers together, and score it on the server. Keep the correct order private until the player completes the challenge.
- Use shared middleware for request logging and error handling. Store request and error logs in `backend/logs/`.
- Use RestClient for all frontend API calls. Send the JWT with authenticated requests, redirect to login on 401 and display an appropriate message on 403. Load application data from the backend instead of using mock data.

## Rules for AI coding assistants

- Follow the existing architecture and keep changes within the requested scope. Preserve working behavior and the current design.
- Reuse existing code where it fits. Avoid unnecessary dependencies and abstractions.
- Test meaningful changes and report what was actually verified. Use temporary test records and clean up only those records.
- Keep passwords, tokens, private configuration, logs and installed dependencies out of Git. Never expose credentials or secrets.
