# Running tests

From the site repository, with the sibling environment running, provision the
dedicated PostgreSQL database before running the repository integration tests.

```sh
compose() { docker compose --file ../black-christmas-environment/docker-compose.yml "$@"; }
compose exec -T app php bin/console doctrine:database:create --env=test --if-not-exists
compose exec -T app php bin/console dbal:run-sql --env=test 'SELECT current_database()'
# Continue only if the query returns black_christmas_test.
compose exec -T app php bin/console doctrine:migrations:migrate --env=test --no-interaction
compose exec -T app ./vendor/bin/pest
```

Use your container runtime's Docker context if needed. Repository integration
tests roll back their writes. Run just the unit suite with
`compose exec -T app ./vendor/bin/pest tests/Unit` to skip database tests.
