# Commands

This folder contains CakePHP console commands for operator and maintenance tasks.

Commands own argument parsing, exit codes, and console output. They delegate account, migration, and domain behavior to injected services or Tables. They do not duplicate workflow rules from the model layer.

`StartupCommand` prepares the application before supervised processes start. Account and admin commands use CakePHP console helpers for readable output.

