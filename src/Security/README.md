# Security operations

This folder contains application-specific cryptographic operations.

`PluginKeyProtection` encrypts stored plugin access keys, decrypts them for the account owner, and creates the keyed digest used for authentication. Plaintext keys must not be logged or included in routine responses.

Never log plaintext keys, keyed digests, passwords, authorization headers, or full uploaded bookmark payloads unless a narrowly scoped diagnostic need is explicitly approved.

Keep identity protocols in `Model/Integration`. Keep authorization decisions in `Policy`. Add a class here only when the concern is a reusable security primitive rather than an account or crash workflow.

