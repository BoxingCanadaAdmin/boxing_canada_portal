# Boxing Canada Portal: installation and operation

Version 0.26.0

## What this plugin does

The plugin turns a WordPress site into the Boxing Canada National Portal:

- **Display:** the portal runs full-screen on its own page, with its own design, so it doesn't depend on the theme.
- **Storage:** all portal data lives in the WordPress database, in the tables `wp_bcp_records` and `wp_bcp_seq`.
- **Sign-in:** members sign in with WordPress accounts. Passwords, sessions and "Forgot your password?" are handled by WordPress.
- **Face ID and passkeys:** members can add a passkey under **My profile** (or when the portal offers it after a password sign-in) and then sign in with Face ID, Touch ID, a fingerprint or Windows Hello. This needs PHP 8 and https; without them the option doesn't show. On boxingcanada.org addresses passkeys belong to `boxingcanada.org`, so they keep working if the portal moves to another boxingcanada.org address.
- **The server enforces access.** Every record is filtered before it leaves the server, and every change is checked before it is saved. Examples:
  - a boxer receives only their own medical records;
  - coaches receive full records only for boxers who chose them;
  - club managers and officials receive readiness statuses, not clinical details;
  - only medical practitioners and PTSO administrators can record examinations.

## 1. Try it on a test site

1. Use a **separate** WordPress installation, not boxingcanada.org itself. A staging site or a new subdomain such as `portal-test.boxingcanada.org` both work.
2. Go to **Plugins › Add New › Upload Plugin**, choose `boxing-canada-portal.zip`, then **Install** and **Activate**.
3. Activation does three things:
   - creates a page called **Portal** (`/portal/`);
   - loads the fictional demo data;
   - creates demo sign-in accounts. The password for all of them is `Password123!`.
4. Open `/portal/`. The sign-in page shows the demo account cards, and the "Quick role demo" bar lets testers switch roles.
5. Settings and data tools are under **Boxing Canada › Settings**: the boxing glove in the WordPress sidebar, just below Dashboard. **Boxing Canada › Open the portal** opens the portal in a new tab.

Each tester can use a different demo account at the same time. Everyone sees the same shared data, which refreshes every few seconds.

## 2. Go live at portal.boxingcanada.org

1. **Hosting:** a server with PHP 8.1 or later, MySQL or MariaDB, HTTPS, daily backups and real cron. See the hosting notes below.
2. **WordPress:** install a fresh copy at `portal.boxingcanada.org`, then this plugin. Add only what's needed:
   - an SMTP or email-delivery plugin;
   - a two-factor sign-in plugin for administrators;
   - a backup plugin.
3. In **Boxing Canada › Settings**:
   1. **Download backup** (habit worth forming).
   2. **Empty the portal.** This deletes the demo data and keeps reference data such as the certification pathways.
   3. **Untick Test mode**, tick **Make it this site's home page**, and save. The portal then uses today's date, and the demo cards and role switcher disappear.
   4. **Make me an NSO Administrator** to link your own WordPress account to the portal.
4. Sign in to the portal and set up:
   - organization pages, Trackie links and Safe Sport contacts;
   - documents;
   - club managers.
5. **Before importing real members, check that Email is set to Hold all emails** (Boxing Canada › Settings › Email). Hold is the default from 0.5.2. The top of the settings page shows the current email state.
6. Bring members in with **Members & Approvals › Import from Trackie**.
   - Keep the portal page open until the "Saving… keep this page open" message disappears: a large file is sent in steps, about 1,000 members a minute. The browser warns if you try to close the page early.
   - Each new member gets an activation email. With Hold on, these are not sent. You can read them in **Email log**, and invited members are listed under Public access › Account activation.
7. **Test the emails:** choose **Send to test addresses instead**, enter your own address, and resend one activation from Public access › Account activation. It arrives at your address, marked with the member it was meant for.
8. **Go live:** choose **Live** only when you're ready for members to receive emails.

### Members with more than one membership

A member can hold several roles, for example a Senior boxer who is also a coach.

- **From the import:** Trackie lists all of a member's memberships in one field. The import gives every role those memberships carry:
  - Coach gives the coach role;
  - Official gives the official role;
  - Senior, U19 (Youth), U17 (Junior C), U15 (Junior B), U13 (Junior A), Masters, Non-Competitive Sparring or Recreational give the boxer role.
- **Main role:** coach first, then official, then boxer. Re-importing adds roles and never removes them.
- **Switching:** members with several roles see a switch at the top of the portal (for example **Coach | Boxer**). Each view has that role's pages and permissions. The portal remembers their choice.
- **Changing roles:** administrators add or remove roles under **Edit account › Also holds**. Members can't change their own roles.

### Email: hold, test addresses, or live

| Setting | What happens |
|---|---|
| **Hold all emails** (default) | Nothing is sent to members. Each email is kept in the **Email log** (the last 200) so you can read it. |
| **Send to test addresses instead** | Each email goes to the test addresses, with "[TEST for member@…]" in the subject and the real recipients at the top. Copies (Cc) to other people are removed. |
| **Live** | Emails go to the member concerned or their parent/guardian. |

- **Apply to every email this website sends:** with this ticked, Hold and Test also cover WordPress itself (password resets, new-user notices) and other plugins on the site, such as the Tournament App or Committees.
  - It's ticked by default.
  - A site upgraded from 0.5.1 that also runs the Tournament App starts unticked, so that app's emails keep flowing.
- **Administrators' own emails:** emails addressed only to this website's administrators or to the test addresses always go through, so administrators can still reset their passwords.

### Creating other administrators

- **PTSO administrators:** an NSO administrator sets a member's role to PTSO Administrator in **Edit account**.
- **NSO administrators:** only NSO administrators can create them.
- **WordPress staff:** to link a staff member's own WordPress login to an existing member record, use **Link another WordPress user to a member**.

## 3. Day-to-day operation

- **Backups:**
  - Boxing Canada › Settings › **Download backup** exports the whole portal as JSON. It contains personal and medical information, so store it securely.
  - Hosting backups of the database are still needed.
- **Restoring:** **Restore a backup** replaces all portal data with a backup file.
- **Updates:** the plugin updates itself from the GitHub releases of BoxingCanadaAdmin/boxing_canada_portal (see section 7). Data is kept. You can still update by hand by uploading a new zip.
- **Automatic Trackie import:** **Members › Automatic import** (NSO Administrators) fetches the Trackie member export on a schedule and imports it on the server, with the same rules as **Import from Trackie**. Choose how often (hourly to weekly, or off), the private https:// export address Trackie provides, and its key or password (stored encrypted, never shown again). **Test connection** reads the export without changing anything; **Import now** runs it at once. The last 20 runs are listed there, and NSO Administrators get a notification when it starts failing. Trackie's own sign-in page has a bot check, so the portal can't sign in to Trackie itself: the export address has to come from Trackie. Scheduled runs use WP-Cron (see section 7 if the host triggers it). The rules are in `includes/class-bcp-trackie-sync.php`, a copy of `TrackieImportModal` in the interface source: change both together.
- **Deleting the plugin:** data is kept. To remove it completely, delete the two `wp_bcp_` tables after taking a backup.

## 4. How it works (for a developer taking over)

| Part | File |
|---|---|
| Plugin start-up, settings | `boxing-canada-portal.php` |
| Record storage and revisions | `includes/class-bcp-store.php` |
| Who may read and change what | `includes/class-bcp-access.php` |
| WordPress accounts linked to members | `includes/class-bcp-accounts.php` |
| REST API (`/wp-json/bcp/v1/`) | `includes/class-bcp-rest.php` |
| Full-screen page, shortcode | `includes/class-bcp-frontend.php`, `templates/portal.php` |
| Admin screen | `includes/class-bcp-admin.php` |
| Portal interface (compiled) | `assets/js/portal-app.js`, `assets/css/portal.css` |
| Coach evaluations: Square intake, private files, outcomes | `includes/class-bcp-coach-eval.php` |
| Membership cards: tokens, scan page, lookups, connected apps | `includes/class-bcp-cards.php`, `templates/card-scan.php`, `assets/js/card-scanner.js` |
| Starting coaching pathway (levels, renames, requirements, tasks) | `data/coach-pathway.json` |
| Demo data | `data/demo-seed.json` |

**Records:** each record is a JSON document in `wp_bcp_records`, identified by a collection and an id (for example `s_users / u-b1`).

**Sync:**
- Browsers call `GET sync?since=<revision>` every 5 seconds, or every 30 seconds when the tab is hidden, and receive only the records they're allowed to see.
- When what a person may see changes, for example a coach accepting a new boxer, the server sends a complete refresh.
- Changes go through `POST write`, which applies the rules in `class-bcp-access.php`.

**Shortcode:** the shortcode `[boxing_canada_portal]` also works on other pages. It shows the portal in a frame there.

**Interface source:** the portal's interface source is in the separate `boxing-canada-portal-source.zip`, with the build steps.

## 5. Known limits of version 0.2

These are the next items to address before real medical data is entered:

1. **Uploaded files** (documents, posters, medical scans) are stored inside the records, limited to about 2 MB each. Coach evaluation files already use private file storage (see section 6); the others should move there too.
2. **Medical records** rely on the server, HTTPS and the database being secure. They aren't separately encrypted, and record access isn't yet logged in an audit trail.
3. **Some checks are coarse.** The server checks who may change each record, but not yet every field inside it. For example, a boxer could alter the coach section of their own pre-bout form by calling the API directly.
4. **Evaluation payments** happen in the Square store. Refunds for declined requests are done in Square; the portal only records them.
5. **Trackie imports with "Testing only" ticked** don't create sign-in accounts. Imported members sign in after activating with their code.
6. **Email changes:** changing a member's email in Edit account doesn't change their WordPress sign-in email.
7. **Automatic completion** of coaching-end requests after 14 days happens when an administrator opens the portal, not on a server schedule.
8. **Fonts** load from Google Fonts.

Also required before go-live: a privacy review (PIPEDA, Québec Law 25) and an independent security test.

## 6. Coach evaluations (new in 0.2)

### How an evaluation flows

1. **A coach pays in the Square store.** Square emails the order to info@boxingcanada.org, from messenger@messaging.squareup.com. The order shows the NCCP # the coach typed ("NCCP ID / Numéro PNCE") and the level they chose.
2. **The order email reaches the portal.** A forwarding rule sends it to an inbound-email service, which posts it to the portal. The portal reads the coach's name, NCCP #, email, level, Regular or Challenge evaluation, order number and amount.
   - **Matched by NCCP #, then email:** the request appears under **Coach Programs › waiting for an evaluator**, and NSO administrators get a notification.
   - **No match, or the level can't be read:** the order waits under **Square evaluation orders** for an administrator to **Match to member** or **Dismiss**.
   - **Duplicates** (the same order or email twice) are recorded but don't create a second request.
   - **Missing emails:** administrators can drag order emails onto **Drag order emails here** (Coach Programs › Square evaluation orders), or click **Choose files**. It takes Outlook .msg files (dragged from Outlook for Windows) and .eml files (dragged from Outlook for Mac, or downloaded from Outlook on the web or Gmail), several at once, including orders forwarded as attachments. Tick **Only check how they read** to test without adding anything. The same order is never added twice, so it is safe to drop an email the automatic route may already have delivered. **Add an order email** still takes pasted text.
3. **Boxing Canada assigns an evaluator.** Evaluators from the coach's province are listed first, with the first one pre-selected, so they get the first opportunity; the waiting list names them too. The evaluator gets a portal notification and an email, and a daily reminder after one day.
4. **The evaluator checks readiness.** The **NCCP readiness overview** shows where the coach stands, what's missing and the pathway chart, filled in from The Locker (NCCP #) and Trackie (membership).
   - An item confirmed another way (for example a course not yet in The Locker) can be marked as met, with a note.
   - If the boxing course is missing, the evaluator can choose a **Challenge evaluation**.
   - The evaluator clicks **Send readiness email**. The portal writes the whole email: where the coach stands, each missing item and where to take it in their province, the evaluation tasks with how each is judged, and the tools and reference documents. The evaluator can add a note to any missing item and a personal message, switch English or French, and preview it, then sends. **Ready** opens the tasks; **Not yet** waits for the courses.
   - Missing multi-sport modules point to the coach's provincial or territorial coaching centre. Keep the list current under **Coaching pathway › Where coaches take courses**. The email's wording is under **Coaching pathway › Email templates › Readiness email**.
5. **Coach and evaluator share one screen.** For each task:
   - The coach adds video links, uploads photos or PDFs of templates (private storage, 20 MB at most), fills in the online forms or writes answers, then submits the task for review.
   - The evaluator assigns videos or skills, gives feedback, and marks the task complete or asks for more work.
   - **What's been sent in** at the top lists, task by task, every link and file the coach has sent, when, and where the review stands, with **Review** to jump to the task. YouTube, Vimeo and Google Drive links and uploaded video files play inside the portal (**▶ Watch here**), next to the evaluation tools.
   - **Request material** on a task asks the coach for something specific. The coach is notified (and emailed, if ticked) and sees the request highlighted on that task until they submit it.
   - Both can comment on each task and send messages.
   - **Evaluation tools:** each task has the evaluator tools from its Evaluation Package as forms, in English and French. They are the achievement rubrics (Appendix D, from "below standard" to "highly effective", with the evidence observed), the performance-analysis checklist (Appendix E), the competency checklist, intervention-frequency tally and 10-second time-management grid (Appendix F). The evaluator saves drafts, which only they and Boxing Canada can see. **Complete and share** makes the filled-in tools visible to the coach, read-only, with the evaluator's comments. The server never sends drafts to the coach.
6. **The evaluator records the outcome** and sends the feedback email. A **certified** outcome updates the coach's level in the portal, and the evaluation appears under **Certified: enter in The Locker** until someone marks it entered.
7. **Boxing Canada mails an updated coach membership card.** A certified coach evaluation creates a task for every NSO administrator: **Membership cards to mail** at the top of the National Overview (and in Coach Programs), plus a 🪪 item in the bell. Each shows the coach, the new level and NCCP #, and the mailing address from Trackie (with **Copy address**). When one administrator clicks **✓ Card mailed** (with an optional note, such as a tracking number), the task disappears for all of them, the coach is notified, and the evaluation records who mailed it and when. Only NSO administrators can mark a card mailed.

The server checks every change: coaches can change only their own work, evaluators only readiness, assignments, feedback and the outcome, and neither can overwrite the other's work.

### Coaches who order an evaluation but aren't members

When a Square order can't be matched to anyone in the portal, open it in **Coach Programs › Square orders**, choose **Match to member**, then **Not a member: give them a number**. The coach's name, email, province and NCCP # are filled in from the order; check them, choose the level and select **Create account and evaluation request**.

The portal gives the coach a Boxing Canada number straight away, creates their evaluation request and emails them (in English or French) their number and an activation link valid for 14 days. Once activated, they sign in with that number or their email and follow the evaluation like any coach.

This isn't a membership: they get no membership card, aren't counted as members and are marked "No membership" in Members. If they buy a membership later with the same email, Trackie's record joins this account and they become a regular member.

### Evaluators who haven't activated their account

Evaluators whose portal account isn't activated yet are still offered when you assign an evaluation, marked **Not activated yet**. The assignment email then includes an activation link and code (a new 14-day code if theirs has expired); they activate, set a password and open the evaluation.

### Evaluators who aren't members

An evaluator doesn't have to be a member of Boxing Canada. In **Coach Programs › Evaluators**, choose **Add evaluator**, then **Add someone who isn't a member**. Enter their name, email, province or territory and email language; their NCCP #, certified level and organization are optional. The portal creates a **Guest Evaluator** account and emails them a bilingual activation link (valid 14 days). If the email already belongs to an account, the portal asks you to pick that member instead.

A guest evaluator:

- can be assigned evaluations straight away, even before they activate (they're marked "Guest" in the assignment list);
- sees only My Evaluation Assignments (the evaluations assigned to them), the Calendar, Safe Sport, Documents and Boxing Canada & PTSOs;
- has no membership card, isn't counted as a member and can't change their own type of access.

Their sections can be adjusted in WordPress > Boxing Canada > Settings > Sections by type of access ("Guest Evaluator (not a member)"). To remove one, use Remove in the Evaluators list.

### Setting up the Square email intake

1. In **Boxing Canada › Settings › Coach evaluations**, copy the **inbound email address (webhook)**. Keep it private.
2. Create an inbound-email address with a service such as Postmark (Inbound stream), Mailgun (Routes) or SendGrid (Inbound Parse). Set its webhook to the address from step 1.
3. In Microsoft 365, add a rule on **info@boxingcanada.org**:
   - **Conditions:** the sender address includes `messaging.squareup.com`, and the message body includes `Coach Evaluation Request`.
   - **Action:** **Redirect** (not forward) to the service's inbound address, so the original sender is kept.
   - Orders for other products are left alone. If one does arrive, the portal records it and ignores it (see **Evaluation product name** in the settings).
   - Microsoft 365 blocks automatic forwarding to outside addresses by default.
   - A Microsoft 365 administrator must allow it for this mailbox, in the outbound spam policy.
4. Place a test order, or drag a real order email onto **Drag order emails here** with **Only check how they read** ticked.
   - If the name, NCCP # or level comes out wrong, send a sample of the email to whoever maintains the plugin, so the reading rules can be adjusted.
5. Set **Evaluation emails sent from** (for example coach@boxingcanada.org). The SMTP or email-delivery plugin must be allowed to send from that address. Replies go to the evaluator, and **Copy evaluation emails to** receives a copy.

### Changing courses and names (for example the 2027 pathway)

Use **Coach Programs › Coaching pathway › Edit**. For each level you can set:

- **Names & dates:** the code, English and French names, scheduled name changes (Instruction Beginner already becomes Club-Level Coach on January 1, 2027), the date it's offered from, and the other names the portal accepts in Square orders.
- **Readiness requirements:** what the evaluator checks, from The Locker, Trackie or the portal.
- **Evaluation tasks:** instructions, resources, what coaches can submit, and the online forms.

Club Instructor and International-Level Coach are already set up, offered from January 1, 2027. For any other new course, use **Add a level**. Evaluations already under way keep the tasks they started with.

The starting pathway ships in `data/coach-pathway.json`. The Locker match phrases are starting points: check them against a real Locker export, using the "coaches match" count beside each one.

### Locker reports and official NCCP status

Import Locker reports under **Coach Programs › NCCP coaching summary**:

- **Multi-Sport – Detail** and **Events – Detail**: the modules and boxing workshops each coach has done. The portal works out each level's status from these and the pathway's requirements.
- **Certification – Detail**: the coach's official NCCP status for each context. When it lists a coach for a level, its status (In training, Trained or Certified) is used instead of the worked-out status.
  - A coach listed as **Certified** is recorded as certified at that level on their membership, with a note in their certification history. A level is never lowered.
  - The report lists every stage a coach reached; the portal keeps the highest.
  - Re-import it whenever you download a new copy. Only the NCCP #, name, region and status are kept: postal codes, gender and municipality are not.

### Hosting notes for evaluations

- **Private files** are stored in `wp-content/uploads/bcp-private/`. They are blocked on Apache by an `.htaccess` file. On nginx, add a `location` rule that denies that folder. Include the folder in backups: the portal's JSON backup contains file records but not the files themselves.
- **Upload size:** the limit is the smaller of 20 MB and PHP's `upload_max_filesize` and `post_max_size`. Set both to at least 20M. Videos should be shared as links.
- **Never store card details.** The portal records only the Square order number and amount.

## 7. Updates from GitHub (new in 0.2.1)

### How sites update

- **Where updates come from:** the plugin checks the GitHub releases of BoxingCanadaAdmin/boxing_canada_portal, not wordpress.org.
- **What sites see:** a new release shows up under **Dashboard › Updates** and **Plugins**, with its release notes under "View details".
- **Settings** are in **Boxing Canada › Settings › Updates**:
  - **Install new releases automatically** is on by default. WordPress checks twice a day and installs in the background, using real cron if the host provides it.
  - **Also install pre-releases** is for the test site only. Pre-releases have tags like `v0.3.0-beta.1`.
  - **Check GitHub now** checks straight away.
  - The same controls are on the **Plugins** screen, on the portal's row: **Check for updates**, and **Auto-update: on (Turn off)**. The Automatic Updates column shows plain "Auto-updates enabled" because the portal manages this setting itself.
- **Managed hosting:** many managed hosts switch WordPress's background updater off for plugins. When the background updater is off, the portal installs its own releases: a scheduled task checks twice a day and runs WordPress's plugin updater, using the same lock as WordPress so the two never run at the same time.
  - Administrators get a portal notification after each update, or after a failure.
  - **Update now** on the settings screen installs a waiting release straight away.
  - Under **How updates install on this site**, the settings screen lists what applies to your site:
    - plugin installs blocked entirely (`DISALLOW_FILE_MODS`): nothing can be installed, so the host has to allow plugin updates;
    - FTP details needed to write files;
    - WP-Cron run by the host rather than by visits;
    - the result of the last update.
- **What an update keeps:** portal data is untouched. Data changes that come with a release (for example a new pathway structure) run on the next page load.
- **Private repository:** the repository is public today. If it becomes private, add this line to `wp-config.php` on each site, with a fine-grained GitHub token that has read-only "Contents" access to the repository:

  ```
  define( 'BCP_GITHUB_TOKEN', 'github_pat_...' );
  ```
- **One-time manual step:** sites running 0.2.0 or earlier don't have the updater yet. Upload the 0.2.1 zip once by hand; every later release then arrives automatically.

### Publishing a release

Releases are published automatically:

1. Change the version with `scripts/bump-version.sh 0.3.0`, along with the changes (including the compiled `plugin/` files from `npm run build`).
2. Merge the change into `main`.

The **Release** workflow then:
- sees a plugin version that has no release yet;
- checks the PHP syntax;
- rebuilds the interface and confirms it matches what's committed;
- creates release `v0.3.0` from that commit, with `boxing-canada-portal.zip` attached and notes generated from the merged pull requests.

Changes merged without a version change don't create a release. If the workflow fails, nothing is published, and the **Actions** tab shows why.

- **Test first:** a version with a hyphen, such as `0.3.0-beta.1`, becomes a pre-release. Only sites with **Also install pre-releases** turned on install it.
- **By hand (optional):** a release published in GitHub's interface also gets its zip attached, but only if its tag matches the plugin version of the commit it points at. Otherwise it stays without a zip, and sites ignore it.

**Rolling back:** download the previous release's zip from GitHub and upload it under **Plugins › Add New › Upload Plugin**, choosing **Replace current with uploaded**. Turn off automatic updates until the fix is released.

## 8. Membership cards (new in 0.5)

Every member can have a card with a QR code. Scanning it shows whether they are a **current member**, their **membership type** and, for people allowed to see more, their details. Other plugins and apps use the same scan to fill in their forms.

### What is on the card, and in the QR code

- **Printed:** name, membership type and role, portal membership ID, province and club, and "Scan to check status / Numérisez pour vérifier". No expiry date: each scan checks the membership on that day.
- **In the QR code:** only a link such as `https://portal.boxingcanada.org/?mc=K7QX2…`. The 26-character code is random (130 bits), so it can't be guessed and reveals nothing about the member.
- **Linked to the member's permanent portal record,** not to the yearly Trackie membership number. When a member renews and the Trackie import updates their expiry, the same card shows them current again. No reprinting each season.
- **Lost or shared cards:** replacing a card cancels the old code immediately, including printed copies.

### What each person sees when they scan

| Who scans | What they see |
|---|---|
| Anyone not signed in (a phone camera at a door) | Current or not, membership type and expiry, and the first name and last initial to match against the card. Changeable under **Tools › Boxing Canada Portal › Membership cards**: also "without the name", or "nothing until they sign in". |
| The member themselves | Their own card details |
| Officials | Identity, competition details (gender, date of birth, Novice/Open, National Team, eligibility to compete) and credentials |
| Medical officials | Identity and competition details, including Annual Medical validity and SCAT6 follow-up |
| PTSO and NSO administrators | Everything, including email and phone |
| Coaches, boxers | The public view |

"Current" means the account is approved and the Trackie **NSO EXPIRY** date hasn't passed. A member with no expiry on file counts as current.

### Day to day

- **Members:** **My card** at the top of the portal. They can save it as an image on their phone, see who has checked it, and replace it if lost.
- **Administrators:** **Members & Approvals › Membership cards › Manage cards.**
  - Filter by role, province, club or card status.
  - **Issue cards** to everyone in the list who doesn't have one.
  - **Print cards** (NSO Administrators only) in one of three layouts: Letter paper with 8 exact-size cards and cut marks; Letter business-card sheets (10 per page, Avery 5371/8371 style); or one card per page for a plastic card printer (CR80). Printed cards are marked printed.
  - **Download card links (CSV)** (NSO Administrators only) for a printing company. The links work like passwords: keep the file private and delete it afterwards.
  - **Replace** a lost, stolen or damaged card. The member is notified.
  - **Scans:** the last 50 checks of a member's card.
- **Scanning in the portal:** officials, medical officials and administrators have **Scan card** at the top. It uses the phone or laptop camera, and also accepts a pasted link or a USB QR scanner that types what it reads.

### Privacy and abuse protection

- Every scan is logged: when, the result, how (phone camera, portal, connected app, website plugin) and who. IP addresses are kept only as a one-way hash. Logs are deleted after 13 months.
- Anonymous checks are limited to 30 per 10 minutes from one device, to stop guessing. Signed-in scanners and connected apps have higher limits.
- Cards can't be created or changed through the portal's sync. Only the card screens above, which check who is asking, can.
- The scan page is never indexed by search engines and isn't cached.

### Using cards in other apps

**Plugins on the same website** (for example Boxing Canada Committees) call:

```php
$r = bcp_card_lookup( $scanned_text, array( 'identity', 'contact' ), 'Committees' );
if ( ! is_wp_error( $r ) && $r['member']['current'] ) {
    $name  = $r['fields']['full_name'];
    $email = $r['fields']['email'];
}
```

They can show a camera scanner with `wp_enqueue_script( 'bcp-card-scanner' )` and `BCPCardScanner.open({ onCode: … })`. WordPress users who aren't portal members, such as check-in volunteers, can be given the `bcp_scan_cards` capability to see competition details when they scan.

**Apps on other websites** (for example a tournament system):

1. Add the app under **Tools › Boxing Canada Portal › Membership cards › Connected apps**.
2. Tick the details it may receive, and copy its key (shown once).
3. The app sends `POST https://portal.boxingcanada.org/wp-json/bcp/v1/cards/verify` with the header `Authorization: Bearer <key>` and the body `{"code": "<what the QR code holds>"}`.

**The answer** has:
- `member.current` (true or false), `member.status` (current, expired, pending, inactive) and `member.membershipType`;
- the details for the allowed scopes;
- `fields`: a flat list ready for forms (`first_name`, `last_name`, `email`, `membership_id`, `province`, `club`, `gender`, `dob`, `eligible_to_compete`…).

Errors are 404 for an unknown card, 410 for a cancelled card, 401 for a bad key and 429 when the rate limit is reached.

[`docs/membership-cards-api.md`](https://github.com/BoxingCanadaAdmin/boxing_canada_portal/blob/main/docs/membership-cards-api.md) in the repository lists every field.

