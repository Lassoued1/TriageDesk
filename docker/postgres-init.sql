-- Runs once on first container init (fresh pgdata volume only).
-- Creates the dedicated test database used by phpunit.xml so the Pest
-- suite (RefreshDatabase) never wipes the dev database.
CREATE DATABASE triagedesk_test;
