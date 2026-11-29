# Feature Specification: change set on `SettingsChangedEvent` (traceability)

**Feature Branch**: `feat/settings-change-set`  
**Created**: 2026-11-29  
**Status**: Implemented (target 1.25.0)  

**Package**: `nowo-tech/instance-settings-bundle`  
**Baseline**: [`../001-baseline/spec.md`](../001-baseline/spec.md), [`../004-image-fields/spec.md`](../004-image-fields/spec.md)  
**Contract**: workspace spec 235 (traceability), request 2026-11-27 "What — InstanceSettingsBundle".

---

## Summary

`SettingsChangedEvent` names the changed fields and the changed secrets. An audit log also needs the values: what a
plain field was and became, and only that a secret changed. The bundle knows which fields are secrets (the field
definitions), so it builds that change set itself and puts it on the event as `changes`, in the common change-set
shape. A host audit listener stores it as is and never keeps its own copy of every section's secret list.

## User Scenarios

### US-1 — An audit row shows what changed (P1)

**Given** a section with a plain e-mail field and a secret DSN, **When** an admin changes both from the form,
**Then** `changes` is `{"from": {"from": "<old>", "to": "<new>"}, "dsn": {"changed": true}}` and no part of the DSN
appears in the event, the log line or any exception.

### US-2 — Long values stay small (P1)

**Given** a text field (`SettingField::text()`) or a string over 500 characters, **When** it changes, **Then** its
entry is `{"changed": true, "from_len": n, "to_len": m}`; the whole set never goes over 16 KB of JSON.

### US-3 — Upgrading changes nothing for existing listeners (P1)

**Given** a 1.24 listener or code that builds the event, **Then** every existing property and constructor call keeps
working; `changes` is an extra trailing optional argument (empty by default).

## Requirements

- **FR-001** `SettingsChangedEvent::$changes` (`array<string, array|true>`, default `[]`, trailing constructor
  argument): filled by every save (`save()`, `saveSince()`; form, API, import, runtime setting). Seed events keep an
  empty set.
- **FR-002** Entry shape (same rules as the common change set): plain `{from, to}`; secret `{changed: true}`; long
  text (type `text`) or string over 500 characters `{changed: true, from_len, to_len}`; 16 KB cap of unescaped UTF-8
  JSON, remaining entries cut to `{changed: true, truncated: true}`, then left out with `_truncated: true`. Strings
  scrubbed to valid UTF-8; NaN / INF as `NaN`, `INF`, `-INF`.
- **FR-003** Values as the form shows them: the effective value (stored, else the default) before and after; an image
  field as the SHA-256 of its stored file (null for none). A field whose shown value is equal before and after is
  absent (a default stored explicitly).
- **FR-004** Masked (`{changed: true}`) whenever the value could be a secret: the field definition is a secret, the
  stored row held a secret before the save (a field switched from secret to plain, an encrypted value), the field is a
  registered secret runtime setting (env-backed, `RuntimeSettingAdminGuard::isSecret()`), or the field is unknown.
  A masked value never enters the before / after snapshots. Guard (audit ZEH): a plain field whose name matches
  `password|passwd|secret|token|key|dsn|credential` (case-insensitive) and a URL field whose old or new value has a
  user-info part (`scheme://user[:pass]@…`) are masked as well.
- **FR-005** No extra query: the before values come from the rows the save reads under its section lock; the after
  values from the normalized values of the same save.
- **FR-006** Worker mode (REQ-RUNTIME-003): `SettingsChanges` is static with no properties; `InstanceSettings` gains
  no state. REQ-RUNTIME-003 rule 6 is unchanged (no new lock, transaction or conflict path).
- **FR-007** No dependency on any audit package: a plain array.

## Success criteria

- Tests (100% coverage): secret masked; long text shown as lengths; unchanged fields absent; env-backed secret
  runtime setting masked; secret-to-plain, plain-to-secret and undecryptable rows masked; 16 KB cap; worker leak (no
  state kept between saves); backward-compatible constructor.
