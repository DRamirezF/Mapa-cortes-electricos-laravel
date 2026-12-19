-- Extensión espacial en la base principal.
CREATE EXTENSION IF NOT EXISTS postgis;

-- Base separada para los tests (PHPUnit contra PostgreSQL real, ver D18).
CREATE DATABASE testing;
\c testing
CREATE EXTENSION IF NOT EXISTS postgis;
