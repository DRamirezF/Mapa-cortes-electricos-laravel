-- Spatial extension in the main database.
CREATE EXTENSION IF NOT EXISTS postgis;

-- Separate database for the tests (PHPUnit against real PostgreSQL, see D18).
CREATE DATABASE testing;
\c testing
CREATE EXTENSION IF NOT EXISTS postgis;
