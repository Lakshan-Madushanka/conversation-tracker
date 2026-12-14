# Spec Delta

## Purpose

Lets a developer open the login page in a local checkout, choose an account role, and sign in as an account with that role without remembering seeded credentials.

## ADDED Requirements

### Requirement: Developer sign-in is offered only in the local environment

The login page SHALL show a developer sign-in control only while the application runs in the local environment. In every other environment the control MUST NOT render, and the developer sign-in endpoint MUST refuse the request rather than authenticate anyone.

#### Scenario: The control appears in the local environment

- **WHEN** a guest opens the login page in the local environment
- **THEN** the page offers the developer sign-in control and lists every supported role

#### Scenario: The control is absent elsewhere

- **WHEN** a guest opens the login page outside the local environment
- **THEN** the page shows no developer sign-in control and does not expose the endpoint

#### Scenario: The endpoint refuses non-local requests

- **WHEN** the developer sign-in endpoint is called outside the local environment
- **THEN** the request is answered as not found, no account is created, and no one is signed in

### Requirement: The chosen role selects the account to sign in as

Developer sign-in SHALL accept exactly one supported account role. When at least one account already holds that role, the existing account SHALL be signed in and no account is created. When no account holds that role, a new verified account with that role SHALL be created and signed in. A role outside the supported set MUST be rejected without creating an account or starting a session.

#### Scenario: An existing account with the role is reused

- **WHEN** a developer chooses a role that an existing account holds
- **THEN** that existing account signs in and no new account is added

#### Scenario: A missing role creates its account

- **WHEN** a developer chooses a role that no account holds
- **THEN** a verified account with that role is created and signed in

#### Scenario: An unsupported role is rejected

- **WHEN** the developer sign-in endpoint receives a role outside the supported set
- **THEN** the request is rejected, no account is created, and no one is signed in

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
