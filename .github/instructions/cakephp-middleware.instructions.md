---
name: "cakephp-middleware"
description: "CakePHP middleware pipeline guidance."
applyTo: "**/*Middleware*.php, **/Application.php"
---


# Middleware

## Framework semantics

Middleware forms the PSR-style request/response queue configured on the Application.

## Required behavior

- Place cross-cutting HTTP pipeline concerns in middleware.
- Do not push domain/persistence logic into middleware by default.
- Respect existing middleware order in the project.

## Anti-patterns

- Middleware as a replacement for every cross-cutting concern

<!-- Derived from chrisshick/cakephp-agent v0.9.0. Source: https://github.com/chrisShick/cakephp-agent. License: MIT; see ../THIRD_PARTY_NOTICES.md. -->
