# Spec Delta

## Purpose

Lets a developer open the login page in a local checkout, choose a specific seeded developer account, and sign in without remembering credentials.

## ADDED Requirements

### Requirement: Developer sign-in is offered only in the local environment

The login page SHALL show a developer sign-in control only while the application runs in the local environment. In every other environment the control MUST NOT render, and the developer sign-in endpoint MUST refuse the request rather than authenticate anyone.

#### Scenario: The control appears in the local environment

- **WHEN** a guest opens the login page in the local environment
- **THEN** the page offers the developer sign-in control, lists available local accounts, and defaults to a learner account when one is available

#### Scenario: The control is absent elsewhere

- **WHEN** a guest opens the login page outside the local environment
- **THEN** the page shows no developer sign-in control and does not expose the endpoint

#### Scenario: The endpoint refuses non-local requests

- **WHEN** the developer sign-in endpoint is called outside the local environment
- **THEN** the request is answered as not found, no account is created, and no one is signed in

### Requirement: The selected account is the account signed in

Developer sign-in SHALL accept one account key and a supported role. The account MUST exist and hold the submitted role. A mismatched or unsupported role MUST be rejected without creating an account or starting a session. Requests without an account key may retain the package's role-based reuse-or-create behavior.

#### Scenario: The selected account is signed in

- **WHEN** a developer chooses one account from the local account list
- **THEN** that exact account signs in and no new account is added

#### Scenario: A role that does not match the selected account is rejected

- **WHEN** the developer sign-in endpoint receives an account key and a different role
- **THEN** the request is rejected, no account is created, and no one is signed in

### Requirement: Local developer accounts are available to choose

The local database seeder SHALL create five verified accounts for each supported role. Re-running the seeder MUST NOT create duplicates.

#### Scenario: A local database is seeded

- **WHEN** the developer account seeder runs in the local environment
- **THEN** five verified learner accounts and five verified admin accounts are available for the login-page picker

### Requirement: Developer sign-in starts a fresh authenticated session

A successful developer sign-in SHALL sign the chosen account in on the web guard, regenerate the session identifier, and send the browser to Home.

#### Scenario: A successful sign-in creates a new session

- **WHEN** a developer signs in through the developer control
- **THEN** the account is authenticated, the session identifier differs from the one before the request, and the browser is sent to Home

### Requirement: Developer sign-in is limited to the configured local hosts

The developer sign-in endpoint SHALL only accept requests whose host matches the configured local hosts. A request from any other host MUST be refused without signing anyone in.

#### Scenario: A non-configured host is refused

- **WHEN** the developer sign-in endpoint is called with a host outside the configured local hosts
- **THEN** the request is refused and no one is signed in
