# AI Usage Log

## Milestone 1 – October 2026

### AI Tools Used
- ChatGPT: Design exploration, generating visual elements, project planning and coding assistance.
- Codex: Frontend implementation, responsive design, debugging and code improvements.

### How AI Was Used

I initially used AI to generate visual elements and design concepts, which I then arranged and customized in Figma to create the desired Rank It interface.

After establishing the design, I used ChatGPT and Codex to help recreate it using HTML, CSS and JavaScript. Codex assisted with implementing the SPA structure, frontend pages, game interactions and responsive layouts.

I reviewed, tested and adjusted the generated code and design throughout development to achieve the intended result. AI was also used to assist with the initial project structure, ERD and documentation.

### Key Prompts
- Implement the static frontend according to the Milestone 1 requirements using simple HTML, CSS and JavaScript.
- Recreate my provided Figma design while maintaining a genuine single-page application.
- Improve mobile responsiveness without changing the desktop design.
- Review the code, identify issues and verify the Milestone 1 requirements.

### Issues and Corrections

1. Leaderboard loading issue

The Leaderboard initially failed to load through VS Code Live Server. After identifying the issue during testing, Codex helped trace it to the SVG markup in dynamically loaded views and corrected the implementation.

2. Mobile layout issues

Some admin tables and decorative elements caused horizontal overflow on smaller screens. These problems were identified during responsive testing and corrected through CSS adjustments.

### Final Review

I reviewed the frontend design, navigation and functionality, made adjustments to the implementation and checked the project against the Milestone 1 requirements.

## Milestone 2 – October 2026

### AI Tools Used
- Codex: PHP DAO development, debugging and testing.

### How AI Was Used

For Milestone 2, I used Codex to help implement the DAO layer based on the five entities and relationships I had already designed in Milestone 1.

Codex assisted with creating the PDO database connection and implementing the BaseDao and individual DAO classes.

I also used it to check the database operations, fix issues and review the implementation against the project requirements.

### Key Prompts
- Implement the existing database design in MySQL with five related tables and sample data.
- Create a reusable BaseDao and individual PHP DAO classes using PDO prepared statements.
- Test CRUD operations and check the implementation against the Milestone 2 requirements.

### Issues and Corrections

1. Sample password issue

One of the initial sample password hashes did not match the expected password. This was found during testing and corrected by generating new hashes.

2. DAO testing issue

An initial update test used the ID field instead of an editable field. The test was corrected to properly check how the DAO handles a record that does not exist.

### Final Review

The database was successfully imported into MySQL, and CRUD operations were tested for all five entities. The SQL structure, relationships, sample data and PHP classes were reviewed against the Milestone 2 requirements.

The existing frontend remained unchanged, and the backend is ready for the next milestone.

## Milestone 3 - November 2026

### AI Tools Used
- Codex: Coding assistance, testing, debugging and documentation review.

### How AI Was Used

I continued developing Rank It using the database structure and DAO classes from the previous milestones. Codex was used as a coding assistant during Milestone 3, helping with the service layer, API routes, Swagger documentation and external API integration.

It was also used to test the backend, identify errors and suggest corrections. The existing frontend, database design and previous milestone work were preserved.

### Key Prompts
- Review the backend and check that all Milestone 3 requirements are covered.
- Test API endpoints, validation and scoring, and identify possible errors.
- Fix the issues found during testing without changing existing functionality.

### Issues and Corrections

1. **Invalid ID handling:** During testing, some invalid attempt IDs caused a server error (500) instead of returning 400. The input validation was corrected, and additional tests confirmed that invalid IDs were handled properly.

2. **Challenge publication:** A code review found that ranking updates could be completed for unpublished challenges. A publication check was added, and tests confirmed that Draft and Pending challenges were rejected.

3. **Date validation:** An invalid date caused an unexpected server error. This was found through API testing, and the date validation was updated to return the correct response.

### Final Review

The services and API endpoints were checked for CRUD operations, validation, scoring and database relationships. Swagger and the World Bank API integration were also tested.

## Milestone 4 – December 2026

### AI use and my role

I used Codex for Milestone 4. I set the scope, asked Codex to follow the CampusEvents examples, and directed it to preserve the existing database, game rules and design. I asked it to test locally with temporary records, and I reviewed everything it created for this milestone.

Codex helped add registration, JWT login, role and ownership checks, middleware, and request and error logs. It connected the player views and all five admin CRUD screens to the API and made World Bank drafts available in the admin interface.

### Issues and corrections

1. **Authentication errors logged the wrong status.** A PHP test showed that a rejected request stopped before returning JSON and left the default status in the log. Codex routed the exception through the central error handler. The repeat test returned JSON with HTTP 401 and logged the correct status.
2. **Home was missing live statistics.** The acceptance review found that Home loaded the real challenge but showed neither the completed-ranking count nor the best score. Codex connected both values to the daily leaderboard. A browser check confirmed that they updated after a saved submission.

### Verification

I tested the application locally by going through the main user and admin features, including login, gameplay, CRUD operations and the World Bank integration. Codex assisted with additional PHP, MySQL and API tests to check for errors and make sure everything worked correctly.

## Milestone 5 – December 2026

### AI use and prompts

I used Codex to audit the merged Milestone 4, separate the frontend API services, review form validation, and prepare a same-origin Apache deployment. I asked it to keep the existing interface and PHP/MySQL stack, exercise the player and admin workflows with disposable records, and verify the World Bank integration.

### Issues and corrections

1. **Password confirmation still counted characters.** Codex initially removed the eight-character minimum from the password field, but its review of the form found the same limit on the confirmation field. It removed the confirmation limit and used exact comparison for the two inputs. Chrome then registered and signed in with a four-character, eight-byte password.
2. **The first Apache smoke check expected the wrong page title.** Both the frontend and API responded, but a temporary test helper looked for the exact title `Rank It`. Codex inspected the returned HTML, corrected the check to account for the complete title, and reran it successfully.

### Verification

Local PHP, MySQL and Chrome tests exercised registration, JWT handling, gameplay, saved results, admin CRUD, Swagger and World Bank drafts. Deployment and hosted database checks are pending hosting access.
