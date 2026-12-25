# Changelog

## 4.6.0

### New

- `$team->member($user)->overrides($permissions, $type)` returns the records of a type, models or external, whose rules decide the member's access. Use it to leave forbidden records out of a list, or to add the allowed ones.
- `load()` without records reads every rule of the member. Checks on any record, including external ones, and team-wide checks then run no queries.

### Changed

- A check decided by a record rule no longer collects the permissions of the member's groups and role.

## 4.5.0

### New

- `$team->member($user)->canGrant(...)` checks that a member holds every permission they are about to give: codes, enums, wildcards, roles and groups (their permissions), and record rules, which are checked on their record. Granting nothing is allowed, and the owner may grant anything.
- `codes()` on roles and groups returns the codes of the permissions they grant.

## 4.4.0

### New

- Limit API tokens to a list of permissions with `Teams::scope()`. The callback returns a `Scope` for the current request, or `null` when it has no limit. Build it with `Scope::to($permissions)`, which accepts codes, enums, and wildcards, and limit it to a team or a record with `in` and `on`. Works with Sanctum, Passport, or any other provider, and no schema or configuration change is required.
- A scope only narrows access. Every Gate check passes only when both the scope and the user's current permissions allow it, so role, group, and record rule changes apply to tokens immediately. The scope also limits your own gates and policies, and applies when the `gate` option is `false`. Checks made with the `member` methods are not limited.

## 4.3.1

### Fixed

- Restore compatible development dependencies for Laravel 10 and its CI builds.

## 4.3.0

### New

- Optional invitation rate limits per team and per email, using Laravel's cache limiter with HTTP `429` and `Retry-After` on exhaustion. Disabled by default; validated attempts count independently of database rollbacks.
- Allow external records identified by a literal type and numeric key in fluent rule writes, member permission checks, and rule queries. Existing Eloquent team checks and Gate integration are retained; no schema change is required.

### Changed

- Store record rules directly in `abilities`, one row per recipient, with native `MorphMany` relations, decisions and deadlines. A new forward migration converts existing assignments and removes `entity_ability`.
- Keep the fluent API and access precedence. Load recipient rules in one query; expose batch `forRecords` and `forRecipients` scopes.
- Move public contexts and the model registry out of `Support`; group unfinished operations in `Pending` and the facade in `Facades`. See the upgrade guide for imports.
- Move group member changes and their events out of the `Group` model into `GroupMembers`.
- Separate member authorization into `MemberPermissions`, team membership changes into `TeamMembers`, and Eloquent team relationships into `HasTeamRelations`, preserving the fluent API and support for independent team models.
- Give `AbilityUpdated` an immutable value payload that remains usable after rule deletion, including queued listeners.

### Removed

- Shared ability definitions, `AbilityAssignment`, and pruning of unused abilities. Forgetting a rule deletes its row.

## 4.2.1

### New

- `User::permission($permission, $team)` queries users granted a team-wide permission by ownership, their assigned role, or team groups, including wildcards and enum codes.
- `$team->add($users)->as($role)` and `$team->remove($users)` accept arrays, collections, and iterables. Batches are atomic, preserve membership observers, and dispatch events per distinct user after commit.
- `allow` and `forbid` rules accept `until($date)`. Deadlines belong to individual assignments, are exposed as Carbon instances on the pivot, and are checked on every authorization, including preloaded rules. `AbilityUpdated` reports deadline changes through `previousExpiresAt` and `expiresAt`.
- A published migration adds a nullable `expires_at` column to existing record rule assignments.

### Fixed

- The database diagram matches the migration columns, nullability, relationships, and unique constraints.

## 4.2.0

### New

- `Member::inspect` returns Laravel's authorization response with the source and reason of an access decision. The response can be returned from gates and policies or authorized directly.
- `PermissionsUpdated`, `GroupMembersUpdated`, and `AbilityUpdated` events report actual assignment changes after commit.
- String-backed enums are accepted for role, group, and permission codes, including mixed arrays in permission methods.
- `$user->accessible()` queries owned and joined teams in one SQL statement, with filtering, sorting, and pagination.
- `$team->rules($record)` queries explicit record rules with their permissions and user, role, and group recipients.
- Unassigned ability definitions can be removed with Laravel's `model:prune`, with assignments rechecked under a lock before deletion.

### Fixed

- Gate integration preserves application authorization responses, typed after callbacks, and grants from later after callbacks.
- Record checks deny models with a missing or null team key, including partially selected models.
- Cancelling role or group deletion preserves their permissions and record rules. Cancelling a team purge preserves its members.
- Accessible team queries and record authorization use the model's database connection.
- Ownership transfers use the current locked team state, including transfers from stale model instances.
- Cancelled membership changes, ownership transfers, and invitation writes roll back without dispatching completion events or sending invitations.
- Invitations reject role models from another team before saving or sending email.
- Ownership transfers clear loaded member and ownership relationships for the team and both owners.

## 4.1.0

### New

- `$team->transfer($user)` makes another user the team owner. Pass a role to keep the previous owner as a member: `$team->transfer($user, 'admin')`.
- `TeamTransferring` and `TeamTransferred` events.
- `Group`, `Member`, and `Invitable` validation rules.
- `$user->invitations` returns the invitations sent to the user's email, and `$invitation->decline()` declines one.
- Expired invitations can be deleted with Laravel's `model:prune` command.
- Factories for teams, roles, groups, and invitations.
- `$team->member($user)->load($articles)` loads the rules for many records at once, so checks on them run no extra queries.
- `grant` and `sync` accept `code => name` pairs to name permissions.

### Changed

- New permissions are named after their code, so `articles.edit` is named `Articles Edit`.


## 4.0.0

Teams 4.0 brings a fluent API, native Gate support, and safer invitations.

```php
$team = $owner->teams()->create(['name' => 'Acme']);

$team->roles()->create(['code' => 'editor'])->grant('articles.view', 'articles.edit');
$team->add($user)->as('editor');
$team->role('editor')->forbid('articles.delete')->on($article);

$user->can('articles.edit', $team);      // true
$user->can('articles.delete', $article); // false
```

This release contains breaking changes. See the [upgrade guide](https://docs.gerassimov.me/teams/upgrade-guide/).

### New

- Fluent API for teams, members, roles, groups, permissions, and record rules.
- `$user->can()`, `@can`, `Gate::authorize()`, and the `can` middleware understand team permissions. Your gates and policies are asked first.
- `$team->member($user)` gives a user's role, permissions, and checks in one team.
- Global groups have permissions of their own.
- Invitation links expire after 7 days.
- "After" events are dispatched once the transaction commits and support queued listeners.

### Changed

- Requires PHP 8.3+ and Laravel 10.30+.
- The `permission`, `ability`, and `role` middleware are replaced by Laravel's `can`.
- The invitation route requires the invited user to be signed in.
- Custom record models must extend the package models.
- The decision cache and the `teams:install` command are removed.

### Fixed

- Records of another team are always denied, even to the team owner.
- Membership rows are validated: the owner cannot be a member, and the role must belong to the team.
- Removing a member also removes their groups and record rules in that team.
- Resending an invitation updates it instead of creating a duplicate.
- Removing a record rule no longer creates permission or ability records.
- Configured table names, foreign keys, and morph aliases are used everywhere.
