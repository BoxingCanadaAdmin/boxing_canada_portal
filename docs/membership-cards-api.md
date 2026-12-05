# Membership cards: developer guide

This guide is for apps that read Boxing Canada membership cards, such as a tournament system or the Committees plugin. Section 8 of `plugin/boxing-canada-portal/INSTALL.md` explains the cards for administrators.

## What a card's QR code holds

A link: `https://portal.boxingcanada.org/?mc=<code>`.

- The code is 26 characters from `A–Z` and `2–9` (no `0`, `1`, `I` or `O`).
- It's random and reveals nothing about the member.
- Send the whole scanned text: the portal finds the code inside it. A code typed on its own also works.

The card is tied to the member's permanent portal record. Use `member.id` (for example `u-b1`) as your stable reference to the member: it stays the same across renewals and card replacements. The Trackie number and the code both change.

## Three ways to look up a card

### 1. A plugin on the same WordPress site

```php
$r = bcp_card_lookup( $scanned_text, array( 'identity', 'contact' ), 'Your app name' );
if ( is_wp_error( $r ) ) {
    // 'bcp_card_unknown' (not a card) or 'bcp_card_revoked' (cancelled). Show $r->get_error_message().
} elseif ( ! $r['member']['current'] ) {
    // A real card, but the membership is expired, pending or inactive.
} else {
    $first = $r['fields']['first_name'];
}
```

- `bcp_card_lookup()` doesn't check who is using your screen. Only request the scopes that person is allowed to see.
- Every call is logged in the member's scan history under the name you pass.
- To show a camera scanner on your page:

```php
wp_enqueue_script( 'bcp-card-scanner' );
```

```js
BCPCardScanner.open({ title: 'Scan a membership card', onCode: function (text) { /* send text to your server */ } });
// or: BCPCardScanner.attach(document.getElementById('scan'), function (text) { … });
```

- The scanner uses the back camera on phones.
- It also has a box to paste or type a link, for a laptop or a USB scanner.
- It works in English and French, following the page language.

- **Action `bcp_card_scanned`** `( $result, $via, $actor )` runs after every successful lookup, from any source.
- **Filter `bcp_card_scanner_scopes`** `( $scopes, $portal_context, $wp_user_id )` changes what a signed-in person sees when they scan.

### 2. An app on another website

1. Create a key under **Tools › Boxing Canada Portal › Membership cards › Connected apps**, ticking the scopes the app needs.
2. Store the key as a secret on your server, never in a web page or a mobile app.
3. Send:

```
POST https://portal.boxingcanada.org/wp-json/bcp/v1/cards/verify
Authorization: Bearer bcpk_…        (or the header X-BCP-Key: bcpk_…)
Content-Type: application/json

{ "code": "<scanned text>", "scopes": ["identity"] }    // "scopes" is optional: ask for less than the key allows
```

The key is allowed 1,200 lookups a minute.

### 3. From inside the portal

A signed-in member's browser can call the same `cards/verify` with the WordPress nonce. The answer depends on the person's role:

| Role | Scopes received |
|---|---|
| NSO and PTSO administrators | all scopes |
| Officials | identity, competition, credentials |
| Medical officials | identity, competition |
| WordPress users with the `bcp_scan_cards` capability | identity, competition |
| Everyone else | the public answer below |

## Scopes

`membership` is always included.

| Scope | `member` keys | `fields` keys |
|---|---|---|
| membership | `id`, `current`, `status` (`current`, `expired`, `pending`, `inactive`), `membershipType` (several joined with " + ", e.g. "Senior + Coach"), `membershipTypes` (the list), `category`, `expiresOn`, `season`, `role`, `roleLabel` | `member_id`, `current` (yes/no), `membership_status`, `membership_type`, `category`, `expires_on`, `role` |
| identity | `firstName`, `lastName`, `membershipId`, `trackieNumber`, `province`, `provinceName`, `ptso`, `club` | `first_name`, `last_name`, `full_name`, `membership_id`, `trackie_number`, `province`, `province_name`, `ptso`, `club` |
| contact | `email`, `phone` | `email`, `phone` |
| competition | `gender`, `dob`, `age`, `ageOnDec31`, `adult`; for boxers also `classification` (novice/open), `nationalTeamLevel`, `eligibility` {`status`, `eligible`, `label`, `annualMedicalValidUntil`}, `scatFollowUpNeeded`, `coaches` [{`id`, `name`, `club`}] | `gender`, `dob`, `age`, `age_on_dec_31`, `classification`, `eligible_to_compete`, `eligibility`, `coaches` |
| credentials | `certifications` [{`program`, `level`}], `nccp`, `evaluator`, `clubManagerOf` | `certifications`, `nccp_number`, `club_manager_of` |

- **`fields`:** every value is a string, ready to put in a form field.
- **`eligibility.status`:** one of `eligible`, `no_medical`, `medical_expired` or `rest` (a medical suspension or rest period). The rules are the same as the Record Book.
- **`current`:** the member's account is approved and the Trackie NSO EXPIRY date hasn't passed.

## Example answer

This is a fictional demo member with all scopes, shortened:

```json
{
  "valid": true,
  "card": { "id": "card-0779f14334fd98472d4fbdfe", "issuedAt": "2026-12-03T21:21:46" },
  "member": {
    "id": "u-c1", "current": true, "status": "current", "membershipType": "Coach", "category": "Senior",
    "expiresOn": "2026-12-31", "role": "coach", "roleLabel": "Coach",
    "firstName": "Marc", "lastName": "Bélanger", "membershipId": "BC-COA-1102",
    "province": "ON", "provinceName": "Ontario", "ptso": "Boxing Ontario", "club": "Bytown Boxing Club",
    "email": "marc.belanger@example.ca",
    "certifications": [{ "program": "prog-coach", "level": "Instruction Beginner" }], "nccp": "5512093"
  },
  "fields": { "full_name": "Marc Bélanger", "membership_id": "BC-COA-1102", "province": "ON", "club": "Bytown Boxing Club", "current": "yes" },
  "scopes": ["membership", "identity", "contact", "credentials"],
  "checkedAt": "2026-12-03T21:21:46+00:00"
}
```

### The public answer

People who aren't signed in, and roles without scanner access, get only this:

```json
{ "valid": true, "public": true,
  "member": { "current": true, "status": "current", "membershipType": "Senior", "roleLabel": "Boxer", "expiresOn": "2026-12-31", "displayName": "Liam T." } }
```

- `displayName` appears only when the portal setting allows it.
- With the "sign in" setting, `member` is `{ "current": null, "status": "sign_in_required" }`.
- Anonymous lookups are limited to 30 per 10 minutes from one device.

## Errors

| HTTP | `code` | Meaning |
|---|---|---|
| 404 | `bcp_card_unknown` | Not a Boxing Canada card, or the member was removed |
| 410 | `bcp_card_revoked` | The card was cancelled or replaced: ask for the member's current card |
| 401 | `bcp_bad_key` | The app key is wrong or was removed |
| 429 | `bcp_rate` | Too many lookups: wait and retry |

## Card management endpoints (portal interface)

These are used by the portal itself. They need a signed-in session and the WordPress nonce.

- `POST cards/mine`: the member's own card, issued on first request.
- `POST cards/issue {userIds}`: issue cards to members without one (administrators; PTSOs for their province).
- `POST cards/revoke {cardId, reason, reissue}`: cancel a card, and optionally issue a new one (the member, or an administrator).
- `POST cards/printed {cardIds}`: mark cards printed.
- `GET cards/scans?userId=`: the last 50 scans of a member's cards (the member, or an administrator).

## Committees plugin integration

The Boxing Canada Committees plugin (repository `BoxingCanadaAdmin/formal-voting`) reads cards in two ways:

- to fill in a new committee member's name, email and province from a scanned card;
- to record attendance at a meeting by scanning cards.

**On the same WordPress site as the portal,** it calls `bcp_card_lookup()`.

**On a different site,** it calls `cards/verify` with a connected-app key:
1. Create the key in the portal with the identity and contact scopes.
2. Enter the key and the portal address in the Committees settings.
