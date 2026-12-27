# Rank It project guidelines

Rank It is an IT 2001 Web Programming project. Players order five items in a daily challenge and earn 20 points for each correct position.

## Stack and folders

- `frontend/` is a responsive HTML, CSS and JavaScript single-page app. Keep hash navigation and player rendering in `js/app.js`, admin forms in `js/admin.js`, and browser session state in `js/auth.js`. Controllers use the feature services in `js/services/`. Put backend endpoint paths in those services and use `js/rest-client.js` for shared HTTP transport. `js/app.js` loads static HTML fragments from `views/`.
- `backend/` uses PHP, FlightPHP, PDO and MySQL. Keep the flow Routes → Services → DAOs → MySQL.
- `docs/` contains the ERD and AI usage log. The SQL export is in `backend/database/`, and Swagger is in `backend/public/docs/`.

## Code and game rules

- Routes parse requests and send JSON. Services handle validation, ownership, scoring and transactions. DAOs hold SQL and use PDO prepared statements.
- Use camelCase for JavaScript and PHP methods, PascalCase for PHP classes, and snake_case for database columns and API fields. Prefer clear names and small functions. Render data safely with `textContent` or HTML escaping.
- Login issues a signed JWT that expires after one hour. Use FlightPHP middleware to verify the token and enforce roles. Public registration creates a regular user. Check ownership in the service layer and enforce admin access on the backend.
- Use UTC for challenge dates. Publish at most one challenge per date with five distinct items. Accept one completed attempt per player per challenge, save it and its answers together, and score it on the server. Keep the correct order private until the player completes the challenge.
- Use shared middleware for request logging and error handling. Store request and error logs in `backend/logs/`.
- Keep required fields and input bounds in the forms, with JavaScript for cross-field and ranking checks. Enforce the same rules independently in backend services. Password boundaries are measured in UTF-8 bytes.
- Use same-origin `/api` requests. Send the JWT with authenticated requests, redirect to login on expired or invalid sessions and display an appropriate message on 403. Load application data from the backend.
- Use `backend/public/` as the production document root. Keep private configuration, Composer files and logs outside it.

## Rules for AI coding assistants

- Follow the existing architecture and keep changes within the requested scope. Preserve working behavior and the current design.
- Reuse existing code where it fits. Avoid unnecessary dependencies and abstractions.
- Test meaningful changes and report what was actually verified. Use temporary test records and clean up only those records.
- Keep passwords, tokens, private configuration, logs and installed dependencies out of Git. Never expose credentials or secrets.
