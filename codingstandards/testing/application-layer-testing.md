## Application Layer Testing
* Application layer testing MUST be written using Pest
* All controllers MUST have pest browser tests.
* All API resources MUST have tests.
* Controller tests MUST be stored in the `tests/ApplicationLayer/Controller` directory.
* API tests MUST be stored in the `tests/ApplicationLayer/API` directory.
* Browser tests MUST identify DOM elements by id, not by content or class.
* Application-layer tests that use the database MUST use a dedicated PostgreSQL database named `black_christmas_test`.
* Test setup MUST explicitly select the test database and verify the database name before running migrations, loading fixtures, or resetting data. If the test database is unavailable, the setup MUST fail.
* Test database setup and resets MUST run inside the application container. Document the setup command alongside the test configuration when it is implemented.
