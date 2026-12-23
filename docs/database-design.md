
# Nexus IT - Database Design

## Database Configuration

- Engine: MySQL
- Database: nexusit
- Character Set: utf8mb4

## User Roles

- Administrator
- IT Technician
- Requester

## Planned Tables

### User Management
- users
- roles

### IT Helpdesk
- tickets
- ticket_categories
- ticket_comments
- ticket_histories

### Asset Management
- assets
- asset_categories
- asset_assignments
- maintenance_records

### Supporting Modules
- knowledge_articles
- notifications
- activity_logs

## Design Principles

- Use primary keys and foreign keys.
- Maintain referential integrity.
- Use Laravel migrations and seeders.
- Store passwords as secure hashes.
- Preserve ticket and equipment assignment history.
- Use database constraints to prevent invalid records.

## Design Assumptions

- Nexus IT serves a single organization.
- Each user has one primary role.
- A ticket can optionally reference an IT asset.
- Each asset can have multiple historical assignments.
- An asset can have at most one active assignment.
- Dashboards use data from existing application tables.

## Status

Initial database architecture. Subject to refinement
during module development.
