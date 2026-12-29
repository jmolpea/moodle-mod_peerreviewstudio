# Changelog

## 1.2.0 (2026-12-29)

No database table or field changes. Settings, capabilities, web services and
stored data keep their names and values. The three new functions are site
settings, all off after installing and after upgrading. The daily retries of
the AI fallback start at 3 days on new sites and at none on sites that
upgrade.

### Changed
- **An AI answer with a grade and no comment is asked again.** A grade that
  comes without feedback (missing, empty or only spaces) used to be stored
  and released with an empty comment. It is now a failed evaluation, like an
  answer outside the scale: the task asks again with the usual waits and
  stores nothing meanwhile. The retries are bounded as before (about an
  hour; several hours when the request limit was reached). This is a
  correction and has no setting.
- **The AI fallback tries again by itself once a day before the tutors are
  told.** When the provider keeps failing or keeps answering without a valid
  grade and a comment, the fallback used to give up after its short retries
  and notify the tutors. It now queues itself for the next day, with a new
  round of short retries, for the number of days set in the new site setting
  "Days the AI fallback tries again by itself before the tutors are told"
  (0 to 7). The tutors are only notified when the last day fails too;
  meanwhile the submission stays ungraded and listed under "Needs
  attention". "None" keeps the behaviour of 1.1.1. A new site starts with 3
  days. A site that upgrades starts with "None": the upgrade stores it, so
  the tutors are told as before until the administrator chooses a number of
  days, in the activities that existed and in those created later. Learners
  who have not accepted the AI policy, and work the AI cannot read, are not
  retried: the tutors are told at once, as before. A fallback
  task that finds the fallback no longer usable (the provider was removed,
  AI was turned off in the course, or the teacher unticked the option) tells
  the tutors too, once, instead of stopping without a word: a daily retry,
  and also the task of the first day, which stopped in silence in 1.1.1.
  Once a teacher has set the grade the fallback does nothing, also when that
  happens while the AI is answering: nothing is stored and the learner is
  not told again. Each task carries the time of its escalation, so a
  submission that is sent back to matching and escalated again is retried by
  one chain only. The fallback itself is still off unless the teacher turned
  it on.

### Added
- **List of AI grades of exactly 100 or 0 from before 1.1.1.** Until 1.1.1 an
  AI answer outside the scale was stored as 100 or as 0. The tutor dashboard
  now shows, closed and only in activities that have any, the submissions
  whose AI grade is exactly 100 or 0 and was stored before the site reached
  1.1.1, with a link to each. It is a list to look at: nothing is
  recalculated, and it cannot tell a cut grade from a deserved one. At most
  100 rows are listed. The upgrade records when the site reached 1.1.1.
- **Optional, off by default: whether the matching can work out.** Site
  setting "Show tutors whether the matching can work out". The tutor
  dashboard shows a calculation with the enrolled learners (and with those
  who have submitted) and the settings of the activity, and says why
  everybody cannot get their reviews when they cannot: too few learners,
  groups that are too small for the group rule, reciprocal reviews avoided
  with too few classmates (each learner, or a group as a whole: with that
  option two learners are matched once at most, so a group needs as many
  pairs as reviews), or more reviews to complete than each submission
  receives. It matches nobody and stores nothing. In separate groups mode a
  tutor who cannot see every group gets the calculation of their own groups
  only, with a note that says it is not that of the whole activity: learners
  of other groups are not counted, not even as possible reviewers, and
  nothing about those groups is shown. That tutor gets no calculation when
  they are in no group, or when reviewers must come from a different group,
  because the result then depends on groups they cannot see.
- **Optional, off by default: resume an abandoned AI grading.** Site setting
  "Resume an abandoned AI grading when a new review arrives". When the AI
  grading of a submission was abandoned because the provider kept failing,
  each later peer review asks for it again. It never acts on a timer and it
  does not resume the AI assessment of a review.
- **Optional, off by default: copy the rubric of another activity.** Site
  setting "Copy the rubric of another activity". Whoever can edit an
  activity finds the option in its menu, chooses another Peer Review Studio
  activity they can also edit, sees its rubric and confirms. The copy
  replaces the whole rubric and is refused once reviews have been made with
  the current one; a review handed in while the rubric is being replaced
  undoes the copy. Up to 200 activities are offered: those of the same
  course, then those of the courses the person is enrolled in, then the rest
  of the site, of which at most 1000 are examined.

## 1.1.1 (2026-12-28)

No database change. Settings, capabilities and stored data are untouched.

### Fixed
- **An AI answer outside the 0 to 100 scale is no longer turned into a
  grade.** An answer of 140 used to be stored as 100, and one of -5 as 0. With
  "Use AI review as fallback when no peer review arrives" on and no peer
  review, that became the highest grade of the submission, released to the
  learner. Such an answer (and one that is not a finite number) is now a
  failed evaluation, like a provider error: the task asks again later, with
  the usual waits, and stores nothing meanwhile. If the provider never
  answers properly, a submission with peer reviews keeps the grade of its
  peers, and one without them stays ungraded and listed under "Needs
  attention", with the tutors told, exactly as when the provider is down. A
  justified 0 and a 100 are still grades, and a number written as text
  ("48") is still read. Grades already stored are not recalculated.
- **An AI answer that arrives after its owner was erased is discarded.** The
  AI answers after seconds or minutes. If a data deletion request for the
  author or the reviewer went through meanwhile, the answer was written on
  the row the deletion had just emptied (grade and AI feedback, which may
  quote the work), and the log event named the former owner. Results are now
  stored with one conditional statement that only matches a row still owned
  by the same person, holding the same version of the work and without an AI
  result; anything else is dropped without grade, notification or event. The
  review of an erased reviewer, and the work of an erased author, are not
  sent in the second request of the same task either. The fallback task also
  stops without telling the tutors about an author who is no longer there,
  and it grades the new version if the author replaced the work while the AI
  was reading the old one. A course reset or the removal of the activity in
  the middle of an evaluation no longer fails the task.
- A submission emptied by a data deletion request is no longer given a grade
  again when grades are recalculated.
- **The notice of a grade set by the teacher no longer announces feedback
  that is still closed.** The override is still released at once, to the
  gradebook and now also to the activity page, where the author sees that
  final grade (never the grades proposed by the peers) while the comments
  stay closed. The author gets a notice that says exactly that, and the
  "feedback available" notice is sent once, when feedback really opens;
  before, the override used it up. Saving the same grade again notifies
  nobody. The hint next to the override field explains all this to the
  teacher.
- Review comments keep everything after a "<" (as in "i<n" or "x<y"): the
  rest of the comment used to be cut off. They are still shown escaped.

### Privacy
- The names of the attached files are no longer sent to the AI: learners
  often name their files after themselves. The AI is told the position and
  type of each file ("ATTACHED FILE 1 (docx)"). The notice shown to learners
  and the privacy description say so.
- The waiting list of submissions that need a reviewer is now described in
  the privacy metadata and exported with the submission it belongs to.

### Accessibility and display
- The two tables of the tutor dashboard sit in a named region that takes the
  keyboard focus, so a table wider than the screen can be scrolled with the
  arrow keys.
- Dark mode: the phase bar and the borders take their colours from the
  theme (the active phase was almost invisible on a dark background), and
  links inside the light notice boxes stay readable.
- Tablets and small laptops, where a course drawer or a block region leaves
  the activity a narrow column: in the submission and review forms the
  label goes above its field instead of being broken letter by letter. Long
  status chips and file names wrap instead of widening the page.
- The help of "AI grade weight (%)" says that the AI fallback does not use
  the weight.

## 1.1.0 (2026-12-14)

### Added
- **AI assistants can build Peer Review Studio activities through Pluginia
  Connect.** When the Pluginia Connect plugin (`local_pluginiaconnect`) is
  installed, its course-building connection can create and edit Peer Review
  Studio activities from an instructional design: submission type, workflow
  mode and dates, reviews per learner and per submission, reviewer matching
  and pool, follow-up days, grades, AI second review and fallback with the
  teacher's AI instructions, completion conditions and the rubric. Every
  change goes through the connector's confirmation or approval in Moodle, and
  the activity is checked with the same rules as the activity form. Site
  settings are never read or written this way. Without Pluginia Connect
  nothing changes.

### Changed
- The checks of the activity form now live in a class shared with Pluginia
  Connect. The form, its fields and its messages are the same.
- **New activity option "Show the reviewed work to the AI when assessing
  reviews".** The AI assessment of a peer review is recorded by the Moodle AI
  subsystem for the reviewer. With the option on, it also receives the
  reviewed submission (only when the AI can read it in full and its author
  accepted the AI policy), as in earlier versions, so the AI can judge whether
  the review matches the work; a copy of the author's work then stays in the
  reviewer's AI records, out of reach of the author's data export and deletion
  requests. With the option off, the AI judges the review on its own (how
  specific, respectful and actionable it is, and whether the rubric levels
  match the comments) and each request carries only what the reviewer wrote.
  The option only has effect while the new site setting "Allow the AI to see
  the reviewed work when assessing reviews" is on; that setting is off by
  default, and while it is off the form shows why the option cannot be
  changed and the AI never receives the reviewed work. The option is off for
  new activities; the upgrade (and the restore of backups made before it
  existed) turns it on only in activities with AI review enabled, the ones
  that already sent the reviewed work. Teachers change it in the activity
  settings, the AI notice for learners says which mode the activity uses, and
  the Pluginia Connect summary says when the AI will see the reviewed work. The default reviewer prompt covers both modes. The AI grading
  of the submission itself is unchanged.
- **Separate groups.** When the activity uses separate groups and the reviewer
  pool is "Any eligible learner", reviewers now come only from the author's
  groups (learners in no group review each other). An explicitly chosen pool
  ("same group" or "different groups") is kept as it is. In the tutor's
  submission view, a tutor without access to every group only sees and picks
  candidates from their own groups, and reviewers from other groups are shown
  without their name.
- Reviewers matched to a submission can download its files once the review
  phase is open for them (or after completing the review), as in the activity
  page; before, the file link also worked during the allocation phase.
- A reviewer matching run is stored as a whole: if it fails half way nothing
  is left half assigned, and the next run retries it.

### Security and privacy
- Learner names in the manual reviewer list are escaped.
- New log events: submission updated, peer review updated (a review saved
  again used to be logged as a new one), submission graded by AI (second
  review or fallback), peer review assessed by AI, reviewer matching run by a
  tutor, and AI policy accepted from the activity.
- The privacy metadata and the data export now include every stored date
  (created, modified, notified, escalated, AI graded). The privacy metadata
  and the AI notice for learners say that the names of readable attached files
  are sent to the AI, and whether the assessment of a review, recorded for the
  reviewer, also carries the reviewed work (see the new activity option).
- The help of "Use AI review as fallback" states that the fallback grade is
  released without a tutor checking it first, and that the option is off by
  default.

### Upgrade notes for administrators
- **New setting: "Allow the AI to see the reviewed work when assessing
  reviews" (off by default).** Moodle shows it on the new settings page of
  the upgrade, with the list of activities whose option is on. While it is
  off, the AI assesses every review without the reviewed work. Turn it on
  only if you accept the trade-off below.
- **AI requests that hold another learner's work.** Before 1.1.0 the AI
  assessment of a peer review always carried the reviewed submission. From
  1.1.0 it only does when the site setting above is on and the activity has
  "Show the reviewed work to the AI when assessing reviews" on; the upgrade
  turns that option on only in activities with AI review enabled. Those
  requests stay in the Moodle AI subsystem, recorded in the activity context
  under the reviewer's name: they hold another learner's work, and that
  learner's data export or deletion request does not reach them. The plugin
  does not delete data of the AI subsystem. To find them, look for "Generate text"
  requests in the activity context in the site AI usage report, where the
  Moodle version has one (Moodle 4.5 has none). If a data request needs them
  removed, do it before deleting the activity or the course: once they are
  deleted, the Moodle privacy tools no longer find those requests. Use the
  Moodle privacy tools: a data deletion request for the reviewer clears that
  reviewer's AI requests (and the rest of the reviewer's data), except in
  contexts whose data registry purpose is protected and has not expired yet;
  and deleting the activity context once it expires in the data registry
  clears every AI request recorded in that activity. With the option off,
  each request carries only the content of the user it is recorded for. The
  plugin settings page shows the same note.
- With separate groups, "Any eligible learner" now matches only within the
  author's groups. A learner alone in their group gets no reviewer, so the
  submission goes to the tutors, or to the AI fallback when it is enabled.
  Choose "Only learners from different groups" to keep crossing groups.

## 1.0.2 (2026-11-17)

### Added
- **Course activity overview (Moodle 5.0 and later).** The course page
  *Activities* overview now shows Peer Review Studio activities instead of
  "information not available". Everybody sees the current phase and, in
  scheduled mode, the deadline of that phase. Tutors also see how many
  learners submitted, how many assigned reviews were completed, and a
  *View* button with a badge counting submissions that need attention
  (escalated and not resolved). Learners see the status of their own
  submission and how many of their required reviews they completed. In
  separate groups mode a tutor without access to all groups only counts
  their own groups. Nothing changes on Moodle 4.5.

## 1.0.1 (2026-11-15)

Corrections found while writing the configuration manual. No setting was
renamed or removed, and stored activities keep their values.

### Fixed
- **Manual mode reminded and replaced reviewers too early.** The inactivity
  clock counted from the moment a reviewer was matched, including the days
  the activity spent in the *Allocation* phase, so reviewers could be
  reminded, or have their review withdrawn, as soon as the *Review* phase
  opened. The clock now starts when the reviewer is told the work can be
  reviewed.
- **Uneven reviewing load when a whole queue was matched at once** (for
  example when submissions close in scheduled mode). Submissions were matched
  one after the other, so the last learners in the queue could end up with
  fewer reviews to do than required while others got more. When the activity
  has no group pool and no reciprocal rule (the defaults), the queue is now
  matched together: every submission still gets the same number of reviewers,
  chosen among the same eligible learners, and the load is spread evenly.
  Existing matches are never changed, and activities that use a group pool or
  avoid reciprocal reviews are matched exactly as before.
- **A partially reviewed submission could be left waiting unnoticed.** A
  submission that received some reviews but not its target, and that had no
  reviewer matched or queued any more (for example after the automatic
  reassignments ran out), did not appear anywhere; in open mode its author
  kept waiting for feedback. It is now listed under "Needs attention" on the
  tutor dashboard as "Partially reviewed; no reviewer pending".
- **The rubric form changed values without saying so.** A criterion weight
  below 0.1 was stored as 0.1, and a criterion with a label but no levels was
  dropped. Both are now reported as errors in the form.
- The default values of the database columns now match the activity form
  (2 reviews per learner and per submission, reciprocal reviews allowed).
  Only activities created outside the form were affected.

### Added
- A link to the online configuration manual, at the top of the plugin
  settings page and of the activity form.

### Changed
- The help of the reminder and reassignment settings says that in manual
  mode, as in scheduled mode, the clock starts when the review phase opens.

## 1.0.0 (2026-11-12)

Full audit before the public release: architecture, database, security,
privacy, permissions, every screen, and the automated tests, which for the
first time run inside real Moodle sites (4.5 to 5.3).

### Fixed: defects that broke features
- **Privacy export and deletion crashed.** The privacy provider called a
  method that does not exist (`approved_contextlist::get_userid()`), so any
  data export or deletion request involving the plugin failed.
- **Restoring a course with logs failed.** The restore task did not define
  the restore log rules that Moodle requires, which throws an exception.
- **The AI review did not work with current models**: the plugin's own
  provider client read only the first block of the answer and sent options
  that current models reject. The client is gone: AI review now uses the
  Moodle AI subsystem (see "Changed").
- **A failed AI call was lost for ever** in the second review (no retry), and
  the fallback review retried without limit. Both now retry for a while and
  then give up; when the fallback gives up the tutors are notified.
- **Permissions did not match their definition.** Module capabilities cloned
  their permissions from core capabilities, which overrides the archetypes:
  guests could see their status, non-editing teachers could not override
  grades. All capabilities now use the archetype defaults (an upgrade step
  aligns existing sites).
- **Submission status mixed two things**: the reviews a submission received
  and the reviews its author wrote. A learner who finished reviewing saw
  "Reviewed" although nobody had reviewed their own work. Status now only
  describes the submission; reviewing progress is shown separately.
- **Reviewers who had left the course were still matched**, leaving
  submissions stuck. Only active participants who can review are matched.
- **Grades were published before the feedback**: the gradebook showed 0 as
  soon as a learner submitted and revealed peer grades during the review
  phase. Grades are now published together with the feedback, and a
  submission nobody reviewed stays ungraded instead of getting 0.
- **Manual mode with old dates blocked submissions.** Dates left over from
  scheduled mode are now ignored in manual and open modes.
- **The grade override rejected the value it displayed** in languages that
  use a decimal comma.
- **A submission could be changed after it had been reviewed** (always, in
  open mode). It is now frozen once reviewers are matched.
- **Changing the maximum grade or the rubric scores left old grades as they
  were.** Stored grades are recalculated from the rubric answers.
- The manual assignment event stored no assignment id (undefined property).
- Reviewer withdrawal notices were sent when the deadline had simply passed.

### Changed
- **Matching waits for the review phase** in scheduled and manual modes, so
  every submission takes part and reviewers are only told about work they
  can start. The manual *Allocation* phase now matches reviewers without
  opening the reviews.
- **Notifications**: authors get one "feedback available" message when it is
  released instead of one per review; tutors get one digest per run instead
  of one message per learner; nobody is notified about an activity they
  cannot open.
- **Tutor dashboard** rewritten: summary, "needs attention" list, and one
  row per participant. It no longer runs a matching simulation per row, so
  it stays fast on large courses. Email addresses follow the site's user
  identity settings, and separate groups are respected.
- **Reciprocal reviews are allowed by default** and the defaults are 2
  reviews per learner and per submission: blocking reciprocity left small
  groups without eligible reviewers.
- Reviewer matching is serialised with a lock, saving a review is one
  transaction, and a double click can no longer create two submissions.
- Database: indexes that match the queries; the upgraded schema is identical
  to a fresh install.
- Submission files are always sent as downloads.

### Changed
- **AI review now uses the Moodle AI subsystem (core_ai).** The plugin no
  longer has a provider, API key, or model of its own, and makes no HTTP
  request itself: every evaluation is a core "Generate text" action, so
  the provider, model, rate limits, and usage reports are the ones of
  Site administration > General > AI. Any provider the site has (OpenAI,
  Azure AI, Ollama, DeepSeek, Gemini, AWS Bedrock, Anthropic, depending on
  the Moodle version) works.
- **The site AI policy is respected.** A learner's content is only sent to
  the AI once that learner has accepted the site AI policy, which they can
  do from the activity. Until then their work is reviewed by peers only,
  and evaluations that were waiting are queued when they accept.
- **The "AI tools" course setting (Moodle 5.1+) is respected**: with AI
  turned off for a course, AI review cannot be enabled and does not run.
- Each request is made for the person who wrote the content (the author
  for a submission, the reviewer for a review), in the activity context.
  A request limit is retried for longer than other failures.
- **Upgrade note**: the plugin's AI provider, API key, and model settings
  are deleted on upgrade. Sites that used AI review must set up an AI
  provider in Site administration > General > AI > AI providers.

### Added
- **Tutor page for each submission**: the work and its files, every review
  received with reviewer, rubric answers and comments, AI assessments, grade
  breakdown, and the tutor actions. Each view is logged.
- **Activity completion rules**: submit, and complete the required reviews.
- **Calendar and timeline deadlines** and activity dates for scheduled mode.
- **Grade category and grade to pass** in the activity settings.
- **Course reset** support (removes learner data, shifts dates).
- **AI review**: a page to test that the site's AI provider answers in the
  format the plugin needs. The AI now reads the text of attached text and
  word processor files (.docx, .odt), and only grades work it could read
  in full.
- Learners see their reviewing progress, the list of their reviews, when
  feedback will be available, and their grade breakdown.
- Tests: 64 PHPUnit tests with a data generator, 4 Behat scenarios, and a GitHub Actions
  workflow that runs moodle-plugin-ci on Moodle 4.5 to 5.3.

### Removed
- Dead code and unused language strings, the retired `reviewed` status, and
  the per-row eligibility columns of the old dashboard.

## 0.9.12 (2026-11-12)

Two defects found while running a full course as a test student.

### Fixed
- **Students and teachers could not see the activity at all.**
  `mod/peerreviewstudio:view` declared
  `clonepermissionsfrom => moodle/course:view`. When that key is present
  Moodle copies the permissions of the named capability and ignores the
  archetype defaults, and `moodle/course:view` is held by managers only.
  The key is removed, so new installs get the archetype defaults
  (student, teacher, editing teacher, manager). An upgrade step grants the
  capability to the student, teacher and editing-teacher archetype roles
  that have no permission set for it yet; roles an administrator already
  configured are left alone.
- **The activity name and description were shown twice** on the activity
  page. Moodle 4.x renders both in the standard activity header, so
  `view.php` no longer prints its own copy.

### Known issues, not addressed in this release
- When the AI answer cannot be parsed as `{"grade", "feedback"}` (for
  example, because the activity prompt asks for a table), the fallback
  review task fails and is retried without limit.
- The "0 / 2 target" indicator does not change after the learner submits
  both assigned reviews.

## 0.9.9 (2026-07-04)

Security, privacy, and configurability pass over the AI second review.

### Changed
- **AI prompts are now configured per activity, not site-wide**: the
  "grade the submission" and "assess the reviewer" prompts moved from
  the site plugin settings into the activity settings form (visible when
  AI review is enabled). Empty prompt fields fall back to the plugin
  defaults. The upgrade step migrates any customised site-wide prompts
  into existing activities so behaviour does not change silently.
- **Richer AI context**: besides the prompt, the AI now receives the
  activity name, the activity description/instructions shown to
  learners, the grading frame, and the full rubric, together with the
  submission (and, for reviewer assessment, the complete peer review).

### Security
- Learner-generated content (submission text, review comments) is sent
  to the AI wrapped in explicit untrusted-content markers, and the
  system prompt instructs the model to never follow instructions found
  inside it (prompt injection defence). Marker text smuggled into a
  submission is stripped before wrapping.
- Rubric labels, descriptions, and level labels are now escaped before
  being rendered in the review form (defence in depth against stored
  XSS via restored course content).

### Privacy
- The privacy provider now declares the external AI provider as an
  external location (`add_external_location_link`), documenting exactly
  which content is sent (activity context, submission text and file
  names, review answers and comments) and that no user names, emails,
  or other personal identifiers are ever included.
- Learners see a clear notice on the activity page when AI review is
  enabled, before they submit anything.

### Fixed
- All remaining moodle-cs (Codechecker) warnings: language string
  ordering in `lang/en` and `lang/es`, inline comment style in
  `lib.php` and the unit tests, and the backtick characters in the
  AI client's markdown-fence stripping regex.

## 0.9.8 (2026-07-03)

### Added
- **Manual queue repair for tutors**: a "Process assignment queue now"
  button on the tutor dashboard retries every pending queue entry
  immediately (instead of waiting up to 10 minutes for the scheduled
  task), and the per-row Requeue / Assign manually actions now also
  appear for submissions whose owner already finished reviewing
  (status "Reviewed") but which are still waiting for reviewers —
  previously that state hid the actions entirely.
- **Optional AI second review** (site-configurable, per-activity opt-in):
  - Site administration > Plugins > Activity modules > Peer Review
    Studio: choose a provider (OpenAI, Anthropic, Google Gemini, or
    DeepSeek), enter the API key, pick a model per provider, and
    customise the two grading prompts (one for grading submissions, one
    for assessing reviewers).
  - Per activity: an "Enable AI second review" checkbox plus a
    configurable AI grade weight (0-100%). The submission grade becomes
    peer average × (100 − weight)% + AI grade × weight%.
  - The AI also assesses the quality of each peer review (rubric
    consistency, specificity, tone); that quality score (0-100) scales
    the reviewer's participation grade.
  - Evaluations run as ad-hoc background tasks after each review is
    submitted, so learners never wait on an API call; grades refresh
    automatically when results arrive.
  - The author sees the AI grade and feedback in a dedicated panel
    (only when feedback is released), with a clear "generated by AI"
    disclaimer; the tutor dashboard shows the AI grade per row.
  - Online text is sent to the provider; attached files are described by
    name only. Backup/restore and the privacy provider cover the new
    fields (AI feedback is exported and deleted/anonymised with the rest
    of the user data).

## 0.9.7 (2026-07-03)

UI/UX and scalability pass.

### Changed
- **Learner submission UX**: after submitting, the workspace now shows a
  clear success banner (check icon, "your submission is stored", last
  submission date) with the submitted text/files preview, and the edit
  form is collapsed behind an "Edit my submission" disclosure instead of
  sitting fully expanded with a second "Submit my work" button. The form
  reopens automatically if an edit fails validation, and its submit
  button now reads "Update my submission" when editing.
- **Tutor dashboard scalability**: filtering (status + name/email search)
  and pagination now happen in SQL (25 rows per page with
  previous/next controls that preserve active filters). Previously every
  submission row was loaded and the expensive reviewer-eligibility scan
  ran for all of them on every page view — O(N²) queries that would not
  survive hundreds of submissions. Eligibility is now only computed for
  the rows on the current page, and the incident panel only scans
  submissions that can actually have incidents (pending queue or
  unassigned), capped at 20 rows.
- **Visual refresh**: success/notice states, focus rings, hover states,
  sticky table headers, zebra-free hover rows, horizontal scroll
  containers for wide tables (no more layout breakage on narrow
  screens), pagination controls, tabular numerals for metrics, subtle
  hero gradient, and `prefers-reduced-motion` support.

## 0.9.6 (2026-07-03)

### Fixed
- `peerreviewstudio_get_rubric_answers_by_review()` used `a.reviewid` as
  the first column of a `get_records_sql()` call; with more than one
  rubric answer per review, Moodle's DML collapses rows with duplicate
  first-column values and emits "Duplicate value found in column
  'reviewid'" debugging warnings. The query now selects the unique
  `a.id` first, so every rubric answer line is preserved.

## 0.9.5 (2026-07-03)

### Fixed
- **Critical**: `peerreviewstudio_get_eligible_reviewers_for_submission()`
  selected candidate submission rows without their `status` column, but
  `peerreviewstudio_evaluate_reviewer_candidate()` reads
  `$candidate->status` to decide eligibility. The undefined property
  coerced to `''`, which never matches the active-status whitelist, so
  **every candidate was rejected as `candidateinactive` regardless of
  their real state** — silently breaking automatic peer assignment for
  any activity with more than one submission (visible as "Warning:
  Undefined property: stdClass::$status" on screen, 0 eligible reviewers
  in the tutor dashboard, and submissions stuck in the pending queue
  forever). Fixed by adding `s.status` (and `s.timesubmitted`, also read
  downstream) to the query. Existing pending queue entries recover on
  their own once the scheduled task or another submission re-triggers
  queue processing. Added a regression test for the positive-eligibility
  path; the previous single eligibility test only checked a reciprocal-
  block case that happened to also return 0 candidates under the bug,
  which is why it went undetected.
- Added an upgrade step that re-grants `mod/peerreviewstudio:view`,
  `:submit`, `:review`, and `:viewownstatus` to the student archetype for
  any role that has no explicit capability override yet. Moodle only
  auto-applies a capability's archetype defaults the first time that
  capability is introduced; sites that installed an earlier build (where
  these capabilities were not yet granted to students by default) never
  retroactively received the corrected defaults, which is why "View the
  Peer Review Studio activity" could still show as manager-only even on
  an up-to-date plugin copy.

## 0.9.4 (2026-07-03)

### Fixed
- Fixed "Incorrect grade array index, must be user id! Grade ignored." on
  every submission/regrade. `peerreviewstudio_grade_user_update()` and the
  null-grade branch of `peerreviewstudio_update_grades()` built the grades
  array indexed by position (`[0 => $grade]`) instead of by user id
  (`[$userid => $grade]`), which `grade_update()` requires; the grade was
  silently dropped from the gradebook every time. Added a regression test
  that reads the grade back via `grade_get_grades()`.

### Added
- Spanish translation (`lang/es/peerreviewstudio.php`), matching every
  string key in `lang/en/`. Previously, on a Spanish-language site, all
  core Moodle chrome (availability, restrictions, common module settings)
  appeared in Spanish while every plugin-specific label (workflow,
  grading, rubric settings) fell back to English, since no translation
  existed.

### Notes
- If an activity does not appear on the course page for a student despite
  "Show on course page" and no restrictions, this is not something the
  plugin's code controls (it never touches `course_modules.visible`).
  Check the activity's availability dropdown for "Available but not shown
  on course page" (stealth) and purge caches
  (Site administration > Development > Purge caches).

## 0.9.3 (2026-07-03)

### Added
- New **Open / self-paced (always on)** workflow mode. Unlike Scheduled
  (date-driven) and Manual (tutor-driven), Open mode has no shared
  activity-wide phase at all: submissions are always accepted, and each
  learner moves through review and feedback on their own as soon as they
  submit and are matched with a reviewer. Designed for rolling,
  self-enrolment courses and OER material where there is no fixed calendar
  and no tutor available to flip phases by hand.
  - `peerreviewstudio_phase_allows_submissions()` / `_reviews()` always
    return `true` in Open mode; per-user access is already gated
    separately by whether the learner has an assignment.
  - `peerreviewstudio_phase_allows_feedback()` now optionally takes the
    submission it is being checked for; in Open mode feedback is released
    to that submission's author as soon as *that submission* reaches its
    reviews-received target (status `closed`), independent of any other
    participant's progress.
  - The date fields (open/close/review-due) are hidden and ignored in
    this mode, so leftover dates from a previous workflow mode cannot
    accidentally gate it.
  - The phase bar shows a single "Ongoing (self-paced)" indicator instead
    of a step sequence.

## 0.9.2 (2026-07-03)

Second aggressive review pass (directory-reviewer / security-audit lens).

### Fixed
- Files embedded in the activity description (intro) returned 404: the
  `pluginfile` callback only served `submission_files`. It now serves the
  `intro` file area too.
- Manually assigning a reviewer to a submission that had already received
  reviews reset its status to `assigned`, losing `partiallyreviewed` /
  `reviewed` / `closed` progress. Manual assignment now only advances
  pre-review states, matching auto-assignment.
- Learners whose own submission reached the reviews-received target
  (status `closed`) were silently excluded from the reviewer pool, starving
  late submissions of reviewers. `closed` is now an eligible candidate state,
  and completing a review no longer downgrades a `closed` submission.
- The review rubric preselected the first level of every criterion, so a
  reviewer could submit without consciously rating anything, and an
  unanswered criterion was silently dropped from the grade calculation.
  Each criterion now starts on a "Choose..." option and server-side
  validation requires a level that belongs to that criterion.
- Deleting an activity instance could leave orphaned assignment/queue rows
  when their submission row was missing; deletion now also clears both
  tables by activity id.

### Added
- `course_module_viewed` event on view.php and
  `course_module_instance_list_viewed` on index.php (standard logging
  expected by the Moodle Plugins Directory review).

## 0.9.1 (2026-07-02)

Hardening release after the pre-publication review.

### Fixed
- Fatal: illegal `void|false` return type in `peerreviewstudio_pluginfile()`
  prevented the plugin from being parsed/installed on PHP 8.1+.
- Fatal: the tutor dashboard renderer declared `stdClass` for the module
  context parameter and crashed for any user with reporting capabilities.
- Scheduled workflow mode now requires the close and review-due dates, so the
  review phase and feedback release always happen (previously the default
  configuration never left the submission phase).
- Editing the activity settings no longer recreates the rubric: criteria and
  level ids are preserved in place, so stored rubric answers survive setting
  changes. The rubric structure is locked once reviews exist.
- Editing a submission no longer requeues it and no longer stacks additional
  reviewers past the reviews-received target.
- Review grades are now proposed in submission-grade space and the submission
  grade is the average of received proposals — the rubric result now always
  drives the grade (previously it was ignored when the review component
  was 0, producing all-or-nothing grades).
- Gradebook item maximum now matches the configured component maximums.
- `pluginfile` access no longer honours cancelled reviewer assignments.
- Replaced the unverifiable `file_get_max_files()` call with a plugin
  constant (20 files per submission).

### Added
- Backup/restore now includes submission files and honours the "include user
  information" backup setting; view/index links are encoded and decoded.
- Privacy provider: userlist provider interface, file export, file deletion
  on delete/anonymise, and complete metadata declarations.
- Standard gradebook callbacks `peerreviewstudio_update_grades()` and
  `peerreviewstudio_get_user_grades()`.
- Scheduled task retrying pending reviewer-assignment queue entries every
  10 minutes.
- Automatic assignment now fills each submission up to the reviews-received
  target instead of assigning a single reviewer.
- Course `index.php` listing, activity icons (`pix/monologo.svg`,
  `pix/icon.svg`), and `FEATURE_MOD_PURPOSE` (assessment) support.
- Capability language strings, `modulename_help`, and other missing strings;
  default rubric content is now translatable (was hardcoded Spanish).
- Accessibility: phase bar exposes `aria-current="step"` and a list role;
  manual-assignment selector gained a screen-reader label.

### Changed
- English language file fully sorted; help texts rewritten to match the real
  grading and workflow behaviour.
- Tutor dashboard computes reviewer eligibility once per participant and
  derives the incident list from the same data (fewer queries per page load).
- README rewritten as user-facing documentation.

## 0.9.0 (2026-05-17)

Initial feature-complete beta: submissions (text/file/both), automatic and
manual reviewer assignment, reciprocal-review avoidance, group-aware reviewer
pools, rubric reviews, tutor dashboard with incidents, requeue, grade
calculation and override, privacy provider, and backup/restore scaffolding.
