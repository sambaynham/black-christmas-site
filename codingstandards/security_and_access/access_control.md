# Access Control
- Privileged web operations MUST require an authenticated user with the appropriate permission.
- Privileged console commands, including playlist imports, MUST be run by an authorized operator with access to the application container.
- A User's permissions MUST be treated as the canonical expression of their capabilities, not their role.
- Roles MUST be treated as permission groupings only.
- Direct role checks MUST NOT be used for access control.
