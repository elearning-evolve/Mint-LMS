=== Mint LMS by Evolve ===
Contributors: elearningevolve
Tags: lms, learning, courses, quizzes, elearning
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.1.196
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A learning management system for WordPress with courses, lessons, quizzes, and progress tracking.

== Description ==

Mint LMS is a learning management system for WordPress. Create courses with lessons and quizzes, enroll learners, and track progress. Content lives as Mint LMS custom post types (courses, lessons, quizzes, questions) — not as normal WordPress Pages or Posts.

**Highlights**

* Courses, lessons, quizzes, and questions managed in the WordPress admin
* Course builder: associate lessons and quizzes, reorder, and publish each item when ready
* Student course and lesson experience with progress and mark complete
* Quiz attempts with points-based scoring; essay questions support pending instructor grading and optional file upload
* Optional AI Assistance: Claude Desktop + WordPress MCP Adapter create **draft** Mint content for review (requires [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) and an Application Password — not OpenAI/Anthropic keys in Mint LMS)
* Soft dependency on MCP Adapter for AI only; Mint LMS runs fully without it

== Installation ==

1. Install from a release zip (recommended) or upload the `mint-lms` folder to `/wp-content/plugins/`.
2. Activate **Mint LMS** through the Plugins screen.
3. Open **Mint LMS** in the admin menu to create courses, lessons, and quizzes.
4. (Optional) For AI drafts from Claude Desktop: install and activate [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/), then follow **Mint LMS → AI Assistant**.

Development checkouts need `composer install` and `npm run build`. Release packages already include a production Composer autoload (`composer install --no-dev`) and built assets — use `dev/build-release.sh` to produce the zip.

Source code, unminified assets, and build tools: https://github.com/elearning-evolve/Mint-LMS

== Frequently Asked Questions ==

= Does Mint LMS replace Pages and Posts? =

No. Courses, lessons, quizzes, and questions are separate Mint LMS content types. The AI Assistant also creates drafts of those types only.

= Does Mint LMS use third-party / AI services? =

LMS features (courses, lessons, quizzes, progress) do not require any third-party API. Optional AI Assistance works through **Claude Desktop** (or another MCP client) connected to your site via the WordPress **MCP Adapter** plugin and an Application Password. Mint LMS does not store OpenAI or Anthropic API keys and does not call those APIs from the WordPress admin for that flow. You can ignore AI Assistant entirely; the rest of Mint LMS works without MCP Adapter.

= What are the requirements? =

WordPress 6.2 or later and **PHP 8.2** or later. Optional AI Assistance also needs the MCP Adapter plugin and a compatible MCP client (e.g. Claude Desktop).

= Do WooCommerce guest checkouts enroll students? =

No. Mint LMS enrollment requires a WordPress user account. Guest orders (no customer account) are skipped until the order is linked to a user. For paid courses, require account creation / login at checkout so the purchaser can be enrolled.

= Does “must watch video” work with YouTube or Vimeo? =

Must-watch progression is enforced for self-hosted HTML5 video only. YouTube, Vimeo, and other oEmbed providers cannot reliably report when playback ends, so those embeds do not block lesson completion. Use a direct video file URL when you need the watch gate.

= Is mid-quiz progress saved on the server? =

When quiz saving is enabled, answers are kept in the student’s browser tab (session storage) so they can continue in the same tab. Progress is not stored on the server, and clearing the tab or switching devices loses unfinished answers. Submitted attempts are stored normally.

= What third-party fonts are included? =

Mint LMS self-hosts the [Inter](https://github.com/rsms/inter) typeface (SIL Open Font License 1.1). The license text ships at `assets/fonts/inter/OFL.txt`. Certificate PDFs also embed Source Serif 4, Source Sans 3, and Great Vibes (SIL Open Font License 1.1). License texts ship in `assets/fonts/certificate/`. No font CDN is used at runtime.

= Do certificate PDFs support right-to-left text? =

No. Dompdf does not support right-to-left layout, so certificate PDFs are left-to-right.

= Third-party libraries =

* Dompdf 3.1 (LGPL-2.1), with php-font-lib (LGPL-2.1), php-svg-lib (LGPL-3.0), Masterminds HTML5 (MIT), and Sabberworm PHP CSS Parser (MIT). Classes are prefixed with Strauss so they do not clash with another plugin.

== Privacy ==

Mint LMS stores course content, enrollments, quiz attempts, and learning progress on **this WordPress site**. It does not phone home or send LMS data to Evolve servers.

Optional AI Assistance uses your own connection from **Claude Desktop** (or another MCP client) to this site through the WordPress [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) and an Application Password. In that flow, Mint LMS does not call OpenAI or Anthropic APIs from the WordPress admin and does not store those API keys. Review your AI client’s privacy policy; you can disconnect the client or revoke the Application Password at any time.

Suggested privacy-policy text is also offered under **Settings → Privacy** when the plugin is active.

== Hooks for developers ==

These hooks apply only to Mint LMS AI creates, edits, and status changes. They do not run when a person edits content in the builder.

= mintlms_ai_can_edit_published =

Filter. Default false. Return true to let AI edit a published item. Capabilities still apply. Quiz attempt protection still applies.

`
apply_filters( 'mintlms_ai_can_edit_published', false, $action, $objectType, $objectId, $userId );
`

* `$allowed` (bool) Whether AI may edit the published item. Default false.
* `$action` (string) Ability name, for example mint-lms/update-lesson.
* `$objectType` (string) course, lesson, lesson-group, quiz, or question.
* `$objectId` (int) Item ID.
* `$userId` (int) Connected user ID.

= mintlms_ai_can_change_status =

Filter. Default false. Return true to let AI publish, unpublish, trash, or restore an item. Mint LMS cannot see approvals itself. Capabilities still apply. The user must be able to publish or delete that item.

`
apply_filters( 'mintlms_ai_can_change_status', false, $action, $objectType, $objectId, $userId );
`

* `$allowed` (bool) Whether AI may change this item's status. Default false.
* `$action` (string) publish, unpublish, trash, or restore.
* `$objectType` (string) course, lesson, quiz, or question. trash-content also accepts lesson_group, and only when the group is empty, including no lessons in trash.
* `$objectId` (int) Item ID.
* `$userId` (int) Connected user ID.

Read abilities get-course, get-lesson, and get-quiz return `status`: draft, published, archived, or trash.

= mintlms_ai_pre_change =

Filter. Runs before an AI create, update, or status change is saved. Return a WP_Error to stop the change. The ability returns that error.

`
apply_filters( 'mintlms_ai_pre_change', null, $change );
`

`$change` contains:

* `ability` (string)
* `object_type` (string)
* `object_id` (int) 0 when the item is being created
* `user_id` (int)
* `fields` (array) The requested changes
* `context` (array) Parent ids needed to call the matching ability again. Lessons and lesson groups include `course_id`. Quizzes include `lesson_id` and `course_id`. Questions include `quiz_id`.

= mintlms_ai_content_changed =

Action. Fires after an AI create, update, or status change is saved.

`
do_action( 'mintlms_ai_content_changed', $change );
`

`$change` contains:

* `ability` (string)
* `object_type` (string)
* `object_id` (int)
* `user_id` (int)
* `before` (array) Previous values of the changed fields. Empty for a create. For a question, includes `option_media`. For a status change, includes `post_status`. For trash, also includes the course, lesson group, lesson, or quiz links that stay stored.
* `after` (array) New values of the changed fields. For a question, includes `option_media`. For a status change, includes `post_status`. For a course publish that also publishes drafts, `children` lists every child whose status changed: `type`, `id`, `before_status`, `after_status`. For a lesson or quiz trash, `children` lists nested quizzes and questions that this trash moved: `type`, `id`, `previous_status`.
* `context` (array) Parent ids needed to call the matching ability again. Lessons and lesson groups include `course_id`. Quizzes include `lesson_id` and `course_id`. Questions include `quiz_id`.

= mintlms_ai_assistant_connectors =

Action. Fires on every Mint LMS AI Assistant page load, after the built-in cards, so any connector plugin can render its own card. When WPUnbound is active and a callback is attached, Mint LMS does not render its own WPUnbound card. Since 1.1.168. Fires on every AI Assistant page load since 1.1.170.

`
do_action( 'mintlms_ai_assistant_connectors' );
`

= mintlms_ai_wpunbound_url =

Filter. Product URL for the WPUnbound card on the AI Assistant page. Default empty. An empty value shows no link and no button. Since 1.1.168.

`
apply_filters( 'mintlms_ai_wpunbound_url', '' );
`

* `$url` (string) Product URL. Empty by default.

== Changelog ==

= 1.1.196 =
* A closed course shows “This course has closed” once on the course page. A passed quiz on a finished lesson says Quiz passed.

= 1.1.195 =
* Settings has a certificate designer: pick Classic, Modern, Minimal, or Bold, add a logo and signature, choose a colour, edit the wording, and preview it. Students download a PDF. Certificates already earned keep the design they were issued with.

= 1.1.194 =
* Local Playwright end-to-end tests cover the quiz timer, retries, drip, closing date, quiz results, and builder settings against an existing site. The suite stays out of the WordPress.org zip.

= 1.1.193 =
* A mixed quiz waiting on essay grading shows the pending heading, not Quiz not passed. A passed quiz on a finished lesson says Quiz passed.
* A student who finished before the closing date can still open the completion page and download the certificate. Lessons stay closed. The dashboard does not call an unfinished closed course complete, and the closed label appears once.
* The Certificate menu in Course settings opens in full and can be used from the keyboard. Quiz settings menus are no longer clipped by their cards.

= 1.1.192 =
* The quiz countdown shows the remaining time again. Student canvas output keeps Alpine bindings on bold, italic, and the other inline tags the player uses, including progress values and tip text.

= 1.1.191 =
* A timed quiz keeps the same start if Start is called again before the limit plus grace. The server, not a restart flag, decides when a new clock begins. A submit after that window is saved as 0 percent, failed, and Time ran out, and the answers sent are not graded. A submit inside the window is graded, and time spent comes from the stored start.
* The countdown shows minutes and seconds from the server deadline and updates every second. Screen readers hear the remaining time once a minute.
* Time ran out and You have used all N attempts appear as notices on the result card. Before Start, a timed quiz shows the time limit and that the clock starts when Start Quiz is pressed.
* A builder link with settings=quiz and view=settings opens Quiz settings, and settings=lesson opens Lesson settings.

= 1.1.190 =
* A timed quiz starts its countdown only when the student clicks Start Quiz or Restart Quiz. The countdown stays visible, and when it reaches zero the answers already given are submitted with a Time ran out result. A leftover start from an abandoned attempt no longer blocks a new attempt.
* A lesson the student already completed stays open if a drip delay is added later. A locked lesson shows the site date and time it opens, on the locked page and on the course outline.
* After the course closing date, nobody can join and enrolled students can no longer open lessons. The course page and dashboard say This course has closed. Progress, attempts, and grades stay, and moving the date later restores access. A student who finished before the date can still download the certificate. Admins and the course instructor can still open a closed course.
* When no quiz attempts remain, the result says You have used all N attempts.
* Quiz settings and lesson settings pages use those titles.

= 1.1.189 =
* Dashboard cards keep their natural height. My courses sits full width under the weekly chart and next steps.
* A failed quiz retake on a lesson that is already complete still shows Continue or Finish course, because the earlier pass still counts.

= 1.1.188 =
* A finished course can be reviewed from the outline, the sidebar, or a lesson link. The overview button reads Review course and opens the first lesson. Review lessons on the completion page does the same. Finish course opens the completion page.
* A preview quiz attempt that saved no essays no longer waits for grading after enrollment. The result asks the learner to retake the quiz to submit essays.
* Essay grading shows Earlier attempt, and an upload with no text says File answer. The completed dashboard headline has no dash, and the side column fills the space beside My courses.

= 1.1.187 =
* Catalog course initials stay centered in the player-sized tile, and the enrollment chip stays at its content width when a theme stretches spans. Cards with no description show lesson and quiz counts. The dashboard empty state lines up with the card text, and both Browse courses buttons use the same icon.

= 1.1.186 =
* Student buttons with icons keep the label on one line and use the player icon size. Reloading a lesson quiz restores the latest failed, pending, or passed result. Dashboard counts completed enrollments and shows a finished state when every course is complete.
* Failed quiz results show the pass mark. Multiple-answer questions say “Select all that apply.” Restart Quiz clears saved answers and upload labels. Result buttons keep the mint button text color.
* Essay grading uses the standard admin button and number field. Points outside 0 to the question maximum are rejected. Older submissions are marked Earlier attempt.
* Zero lesson-group counts stay hidden. Remaining British spellings such as catalogue and enrolments now use American spelling.

= 1.1.185 =
* Catalog cards use the player lesson icon, equal-height rows, and a View course button with no inner box. Course pages hide zero counts and mark preview lessons. Empty course lists link to the catalog.
* Locked lessons and the player share the same enroll button labels. Preview quizzes with only essay questions ask unenrolled learners to enroll. Score counts match the questions that were scored.
* Saving a question shows one notice. The course builder loads its first requests together and no longer asks for the course structure twice.

= 1.1.184 =
* Student catalog, course lists, locked lessons, sign-in, errors, and certificates use the same mint card and button styles as the course player. Mint buttons keep their text colour under theme link styles.
* Reloaded quiz results show the time spent on that attempt. Unenrolled preview scores ignore essay questions that were not collected.
* Course builder waits for lesson, quiz, and question data before showing titles, and long titles wrap. Essay submit method and other question settings save.

= 1.1.183 =
* Preview quiz results stay visible after reload for logged-in learners who are not enrolled, with the course enroll button. Preview essay answers are not sent for grading until the learner enrolls.

= 1.1.182 =
* Free preview lesson quizzes work as a sample: logged-out visitors are asked to log in, and logged-in visitors who are not enrolled can take the quiz without saving course progress.

= 1.1.181 =
* Free preview lessons are view-only for essay uploads. Learners must enroll before uploading a file. The Plugin URI is now distinct from the Author URI.

= 1.1.180 =
* Essay uploads require an essay-upload capability, enroll responses hide another user's email without list_users, and the Plugin URI is the plugin author site.

= 1.1.179 =
* README: PHP requirement matches the plugin header (8.2).

= 1.1.178 =
* The AI Assistant header action button is the same size as Open steps.

= 1.1.177 =
* Connector cards on the AI Assistant page can put one action in the header, where Open steps sits.

= 1.1.176 =
* Config and connector blocks on the AI Assistant page scroll inside their box, so small screens no longer get page-wide horizontal scroll.

= 1.1.175 =
* A closed AI Assistant option card with no requirement notice no longer keeps an empty body strip.

= 1.1.174 =
* Open steps sits in the option card header, with a chevron that turns when the steps open.
* Status checks show four equal cards, two on each row, including the MCP endpoint status.
* The MCP endpoint URL sits in its own box under those cards, with Copy on the same row as the field.
* Copy on Option A and Option B sits at the right of the endpoint row.
* Status cards and the MCP endpoint box lift and turn mint blue when the pointer is over them.

= 1.1.173 =
* The AI Assistant page shows what AI can and cannot do directly after Status checks.
* Option C no longer shows Open steps when Mint LMS has no WPUnbound steps to display.
* Option card titles and status chips stay on one line, with the description below.
* What AI can and cannot do is shown as an Action, Allowed, and Detail table.
* Status checks show Abilities API, MCP Adapter, and Application Passwords as tiles. The MCP endpoint stays Missing until MCP Adapter is active, and a missing MCP Adapter tile offers the same install, activate, or ask action as Option A.

= 1.1.172 =
* AI Assistant option cards are named Option A, Option B, and Option C, and each card keeps its steps closed until Open steps.
* A mouse click inside an AI Assistant card no longer shows a focus border.
* Keyboard focus shows a visible ring, and a disabled Copy button shows its tooltip on focus.

= 1.1.171 =
* Disabled AI Assistant cards no longer show a card-wide hover box.
* A disabled Copy button stays focusable and shows a short tooltip that says what to install or fix before copying.

= 1.1.170 =
* The AI Assistant requirement hover box stays inside the disabled card and the screen.
* Disabled-card step numbers use the same muted colours as the rest of the card.
* The published-edit check for attaching a standalone lesson now goes through a Mint LMS service instead of a WordPress filter call in the Application layer.
* The mintlms_ai_assistant_connectors action fires on every AI Assistant page load, after the built-in cards.

= 1.1.169 =
* Disabled AI Assistant cards now look disabled, and the missing-requirement notice sits inside the card.
* The requirement hover box stays off the Install and Activate buttons, and it closes when the pointer and focus leave.
* If WPUnbound is active and nothing renders its connector card, Mint LMS shows a short WPUnbound is active card.

= 1.1.168 =
* The AI Assistant page shows Claude Desktop, WPVibe, and WPUnbound cards, and each card says what is still missing.
* New action mintlms_ai_assistant_connectors and filter mintlms_ai_wpunbound_url for the WPUnbound card.
* The AI limits text now says publishing and trashing stay off until a connector plugin asks for approval.

= 1.1.167 =
* Overview Remove is hidden when the item has no course, lesson, or quiz to leave.
* A question with no quiz now says it is not attached to a quiz.
* Overview stat labels use the singular when the count is 1.

= 1.1.166 =
* A standalone lesson no longer shows lesson group ideas that only apply inside a course.
* Remove dialog hints can be translated.

= 1.1.165 =
* A standalone lesson now lists every quiz on that lesson, with the real lesson name and updated date.
* The Lessons list gives titles more room now that the Quizzes column only shows the quiz count.

= 1.1.164 =
* Overview subtitles on a standalone lesson no longer say the list is from a course.
* User-facing sentences use plain words instead of em dashes.

= 1.1.163 =
* The Quizzes overview subtitle is clearer when the list is limited to the quiz you opened.
* Overview Add buttons are hidden on screens where they cannot be used. They still disable while something is saving.

= 1.1.162 =
* The Quizzes list shows the lesson under each quiz title. The Questions column keeps the count.
* The Lesson Groups list no longer repeats the lesson count under the title. Empty groups show Empty.

= 1.1.161 =
* Overview table headings line up with their columns again.
* The Lessons overview stacks on small screens like the other tables.

= 1.1.160 =
* The Lessons list shows each lesson's group under the title. The Quizzes column shows the quiz count only.
* The ungrouped-lessons note uses WordPress plural translations.
* Overview tables keep Updated dates clear of Edit and Remove.
* Quizzes and questions show their Updated dates.
* The Questions list shows each question's type.

= 1.1.159 =
* Ungrouped lessons are no longer counted as a lesson group. The player shows a lesson icon for them, and the Lessons list shows each lesson's group.
* Instructors see search hints that match what they can search: name, or a full email address.

= 1.1.158 =
* Instructors can no longer list site user emails. They can search learners by name or user ID, or look up one person by a full email address they already know.

= 1.1.157 =
* The Lesson Groups page lists only real lesson groups. Lessons that are not in a group stay on the Lessons page.
* Student course and lesson outlines number only real lesson groups, so ungrouped lessons do not shift the first group to 2.

= 1.1.156 =
* Open Quiz In Mint LMS Builder and Open Question In Mint LMS Builder open the builder again from the WordPress editor.

= 1.1.155 =
* Publishing a quiz now stops if the quiz did not save.
* If the passing score is not valid and quiz settings are closed, the error is shown so you can see why the quiz did not save.

= 1.1.154 =
* AI edit errors now say which field failed and why.
* A standalone lesson can be moved into a lesson group, and that move can be undone while the lesson is still a draft with no student progress.
* Passing score must be a whole number from 0 to 100 in the builder, the REST API, and AI quiz edits. Bad values are refused and nothing is saved.
* Reading a lesson also lists its quizzes.
* Lesson group create and update results no longer include a status, because lesson groups have no status.

= 1.1.153 =
* Builder breadcrumbs always open the course, lesson or quiz they name.
* Opening a quiz keeps where you came from, so breadcrumbs and back work as expected.

= 1.1.152 =
* Permanently deleting a course also removes its lessons, quizzes, questions, lesson groups, enrollments and progress.
* Deleted courses are removed from WooCommerce products and from other courses' prerequisites.
* Uninstall with data removal also clears Mint user data.

= 1.1.151 =
* Ungrouped lessons in the builder now shows only lessons without a lesson group.

= 1.1.150 =
* Clearer approval message for AI connectors.
* Student link handling no longer needs the PHP DOM extension.
* Faster quizzes with many option images.
* Coding standards cleanup.

= 1.1.149 =
* AI undo works for questions without option images.
* Quiz publish reports the questions published with it, so they can be undone.
* Empty lesson groups created by AI can be undone.
* AI reads show whether an item is draft or published.

= 1.1.148 =
* AI can publish, unpublish, trash or restore Mint content only after a person approves it through an approval tool.
* Developer filter for approved AI status changes.
* AI question edits keep option images with the matching option text.
* AI change hooks include parent ids so a change can be undone.
* Restoring a trashed lesson or quiz also restores children that trash moved.

= 1.1.147 =
* AI can edit draft courses, lessons, lesson groups, quizzes and questions.
* AI cannot change answers, scoring or questions of a quiz that students have taken.
* New developer hooks for AI changes.

= 1.1.146 =
* In questions with image options, text options keep their normal look; only options with an image show it.

= 1.1.145 =
* Image answer cards are compact and always show the whole image.
* Builder link popover uses Mint colours and keeps its buttons on one row.

= 1.1.144 =
* Builder link popover uses Mint buttons and is easier to use.
* Students see the link address in a tooltip on hover.
* Questions with image options show even image cards on desktop and mobile.
* A site's own links with or without www open in the same tab.

= 1.1.143 =
* Builder editors show a link popover to open, copy, edit or remove a link.
* Student links to other sites open in a new tab, so quizzes are not lost.
* Quiz progress bar fills as questions are answered and shows answered/total.
* Course materials can be saved on their own.
* Answer options can be image-only.

= 1.1.142 =
* Course materials are now shown on the course page.
* Answer options can have their own image; option text stays the answer.
* Old option images saved as HTML are moved to the new image field.
* Fixed: opening a single-statement True/False question in the builder no longer replaces it with "Option 1 / Option 2".

= 1.1.141 =
* Links in lessons, questions, materials and result messages are now clearly visible to students.
* Links are visible in the builder editors, and can be edited or removed.
* Reset all attempts also removes that quiz's essay submissions, so the grading list stays accurate.

= 1.1.140 =
* Publish dialog radios now look exactly like the course settings choices.
* Cancel buttons in dialogs lift on hover like other Mint buttons.
* Adding a link now links the selected text again, and only safe web addresses are accepted.
* Quiz settings reset button has a clear name that says what it does.

= 1.1.139 =
* Publish dialog radios use the same Mint style as other choices.
* All confirm dialogs share one Cancel and one primary button style.
* Reset attempts, permanent course delete and remove student now use Mint dialogs instead of browser popups, and their text is translatable.
* Adding a link in the lesson editor now uses a Mint dialog instead of a browser popup.
* Removed unused dialog styles.

= 1.1.138 =
* AI course drafts can add lessons without a lesson group; groups are created only when asked.
* AI structure schema describes courses, lessons, groups, quizzes and questions.
* AI errors show the exact item path.
* AI titles drop script and style content.

= 1.1.137 =
* Publish dialog radio buttons use the Mint accent colour.
* AI structure drafts report ignored fields as warnings.
* AI titles are cleaned and slugs always come from the cleaned title.
* AI Assistant page explains connector plugins for Claude web and recommends a limited account.

= 1.1.136 =
* Course publish dialog: two clear choices and one Publish button, easier to use on desktop and mobile.

= 1.1.135 =
* Single and publish-all use one readiness rule: a question needs an answer type and question text before it goes live.
* Publishing a quiz no longer publishes questions that have no text; they stay draft and are listed.
* Publish skip reasons are translatable.
* Publish dialog shows at its full width.

= 1.1.134 =
* Includes the WordPress.org review fixes from 1.1.82 (progress and enrollment permission checks, escaping, legacy AI key cleanup).
* AI get-course lists the quiz ids attached to each lesson.
* AI read abilities return not found for content the user cannot view.
* Clearer field names in AI create-question errors.
* Draft preview shows the preview-only message on draft quizzes.
* Course publish dialog lists draft lessons, quizzes and questions, with an option to publish the course and all its drafts together.

= 1.1.133 =
* AI-created true/false questions now use Mint's statement format and render correctly.
* Progress refresh no longer misses a content change made while a background refresh is running.
* AI-created true/false questions that stored options True and False should be recreated.
* AI can create multiple-answer and essay questions; invalid answer keys now return a clear error instead of being changed silently.
* True/false questions: one statement works as a classic True/False question, and authors can mark statements all true or all false.

= 1.1.132 =
* Background progress refresh runs one batch at a time on large courses.
* Learner dashboard and My Courses load progress for all courses in a few queries.

= 1.1.131 =
* Learners no longer see draft lessons; progress and completion count published content only.
* A completed course stays completed, with its certificate, even if lessons are added later.

= 1.1.130 =
* Preview drafts now opens the course player as a student would see it, with drafts included and nothing saved.
* Course content table uses the same lesson and quiz cards as Builder Preview; each lesson and quiz expands on its own.
* Students see question counts only, never question text, on the course page.
* Progress, quiz attempts and essay uploads are refused on draft lessons, quizzes and questions, and during draft preview (checked on the server).

= 1.1.129 =
* Course content table: each lesson expands to show its quizzes, with Expand all / Collapse all; works with or without lesson groups.
* Editors see one Draft tag per draft lesson or quiz.

= 1.1.128 =
* Draft notice is fully translatable and also counts draft questions.
* Faster course page for editors on large courses.

= 1.1.127 =
* Editors now see draft lessons and quizzes in the course content table with a Draft tag; one Preview drafts button.

= 1.1.126 =
* Editors now see a draft notice and a Preview drafts button on courses whose content is still draft.
* Students no longer see an error screen on courses with no published lessons.
* Course builder shows ungrouped lessons on the Lesson Groups overview and no longer counts them as a lesson group.

= 1.1.125 =
* AI read abilities: list-courses, get-course, get-lesson, get-quiz, search-lessons (title only).
* Lesson search fix and permission-filtered results.
* Orphan lessons can only be read by their author or content admins.
* get-course now returns lesson count, student count and author name.
* AI boundary tests; MCP Adapter notice now shows only on the Mint LMS plugin row.
* AI Assistant page is now a setup guide with status checks and Claude Desktop config, available to admins and instructors.
* Privacy policy text updated for AI read access.

= 1.1.124 =
* Restore clear mint hover on dashboard cards, tabs, week options, and Students/Enrolments tables.

= 1.1.123 =
* Dashboard finishing pass: calmer product UI (mint as accent only), cleaner cards/tables, refined hover.

= 1.1.122 =
* Dashboard text uses black ink instead of dark-green labels.

= 1.1.121 =
* Dashboard Mint-blue theme pass: stronger #98FBCB surfaces (less white), and clearly visible mint hover across Overview/Students/Enrolments/Sales.

= 1.1.120 =
* Dashboard visual system polish: mint page atmosphere, stronger hierarchy, elevated cards/panels, and refined Students/Enrolments/Sales tables.

= 1.1.119 =
* Dashboard hover polish: week options, Students/Enrolments/Sales table rows, and related cards show clear mint hover.

= 1.1.118 =
* Enrolments week picker and Live badge restyled to Mint (custom mint dropdown, no native blue select).

= 1.1.117 =
* Enrolments over time chart defaults to the current week with a week-range filter (e.g. Dec 10 – Dec 17 2026).

= 1.1.116 =
* Admin header search is fully global: matches across courses, lessons, quizzes, questions, and course settings (balanced by type, not questions-only).

= 1.1.115 =
* Admin header: remove New course; global search finds courses, lessons, quizzes, questions, and settings pages with page labels.

= 1.1.114 =
* Fix Dashboard Mint header clipping under the WP admin bar; restore full header (Dashboard label, Search courses, New course).

= 1.1.113 =
* Restore the Mint LMS admin header on Dashboard (brand + Dashboard label + course search).

= 1.1.112 =
* Students / Enrolments / Sales panels get Mint panel UI, count pills, and CTAs (full student progress, manage students, WooCommerce orders).

= 1.1.111 =
* Dashboard Courses tab opens the WordPress courses list (edit.php?post_type=mint-course).

= 1.1.110 =
* Dashboard audit fixes: chart day labels use site timezone + clear dates; KPI deltas avoid fake +100% when previous period was empty; report deltas exclude cancelled enrolments.

= 1.1.109 =
* Dashboard Students / Enrolments / KPIs now include completed enrolments (not only active), with real progress from progress summary (100% when finished).

= 1.1.108 =
* Fix Chart.js bars/lines not drawing on the Admin dashboard: keep chart instances outside Alpine reactive state.

= 1.1.107 =
* Fix Admin dashboard Chart.js graphs not painting (enrolments, course status, sales): size the wrapper only and draw after layout.

= 1.1.106 =
* Dashboard Reports tab opens the Mint LMS Reports page (mint-lms-reports) instead of an in-page panel.

= 1.1.105 =
* Admin dashboard charts (enrolments, course status, sales) now use Chart.js with Mint-themed colours and tooltips.

= 1.1.104 =
* Admin / Manager / Instructor dashboard matches the Mint Admin Dashboard design with real role-scoped KPIs, enrolment chart (7/30/90), best courses, course status, Courses / Students / Enrolments / Sales / Reports tabs, and CSV export (no sample data).

= 1.1.103 =
* Fix My Learning “Lessons this week” empty chart: count completions in site timezone and server-render bars so completed lessons show the day they were finished.

= 1.1.102 =
* After the last lesson/quiz, the primary CTA is Finish course (not Continue) and opens the course complete screen; Continue stays when a next lesson exists.

= 1.1.101 =
* Quiz review makes incorrect attempts obvious: wrong picks use red (not mint), Incorrect badge is a clear red pill, and failed result banner uses a fail tone.

= 1.1.100 =
* My Learning (Back to my courses) matches Mint Student Dashboard Simple Design v2 on a Mint canvas, with real attempt-based continue hero, stats, weekly chart, course cards, next steps, and coming up.
* Dashboard aggregates lessons finished, average quiz score, and study days from the learner’s completions and passed quiz attempts.

= 1.1.99 =
* Student course-complete screen matches Mint Course Complete Design with real attempt-based stats, progress bars, catalog/review actions, and optional certificate.
* Course review requires a star rating (tip if missing) and shows a clear Review submitted state after save.
* Reports shows Course reviews for Admin, Manager, and Instructors (own courses).

= 1.1.98 =
* Allow unchecking a selected quiz answer by clicking it again (student attempt + admin Correct answer / True-False).

= 1.1.97 =
* Fix Submit Quiz silently no-oping after a prior pass; show Continue/Restart instead of a dead take UI.

= 1.1.96 =
* Fix duplicate Next lesson CTAs during quiz; require an answer before Submit Quiz is enabled.

= 1.1.95 =
* Fix student quiz grading counting draft questions the learner never saw (false 50% / Incorrect rows).

= 1.1.94 =
* Fix quiz Next Question / Submit CTAs staying hidden or stuck disabled after selecting an answer; Continue after pass.

= 1.1.93 =
* Match student course overview to Mint Course Overview Design (hero, progress ring, expandable groups, tipbox, canvas).

= 1.1.92 =
* Match student lesson and quiz player to Mint Lesson Quiz Design (steps, hero card, q-* options grid, actions).

= 1.1.91 =
* Match student course-content sidebar to Mint Course Sidebar Design (groups, lesson states, collapsed icon rail).

= 1.1.90 =
* Fix collapsed course-content rail: hide lesson/quiz rows and labels so only group icon tiles show.

= 1.1.89 =
* Fix student player Alpine boot (sidebar collapse / section toggles / CTA visibility) by safely encoding player config in x-data.

= 1.1.88 =
* Serve the student course player as a theme-independent Mint canvas and keep steps / Start Quiz / Mark Complete / Next CTAs visible (Student v2).

= 1.1.87 =
* Fix student player sidebar expand, steps row, and Start Quiz / Mark Complete CTAs (match Student v2).

= 1.1.86 =
* Fix course overview Expand pill alignment (label + chevron centered).

= 1.1.85 =
* Student course overview and player match the Course Preview (Student) v2 design (hero, curriculum, lesson shell, buttons/hovers).

= 1.1.84 =
* Student player: content first, then Start Quiz / Next; nested Quiz in curriculum; lesson completes only after quiz pass when required.

= 1.1.83 =
* Require object-level edit caps and nonces before quiz/question builder link repairs and question title sync.

= 1.1.82 =
* Student curriculum shows a Quiz hint under lessons that have a published quiz to attempt.

= 1.1.81 =
* Student Mark complete only requires published quizzes with published questions (same as the player UI).

= 1.1.80 =
* Plugin Check: plural i18n placeholder, replace WooCommerce heredoc inline JS, Tested up to 7.2, sanitize builder return query args, prefix-scope quiz settings view vars.

= 1.1.79 =
* Keep student canvas Alpine bindings (:key, :checked, @change, etc.) after OutputKses filtering.

= 1.1.78 =
* Display name set to Mint LMS by Evolve (slug mint-lms unchanged).
* Enqueue inline admin/student CSS and WooCommerce product-type JS via wp_enqueue / wp_add_inline_*.
* Escape student canvas, video embeds, and certificate HTML through allowlists.
* Require a nonce before creating a host quiz for an unlinked question (CSRF).
* Uninstall wipe deletes student pages only when they are Mint-owned shortcode-only pages.

= 1.1.77 =
* Lesson Settings Video URL (and other full-width fields) no longer shrink into the toggle column.

= 1.1.76 =
* Lesson Settings uses the same toggle layout as Quiz Settings (fixed toggle column; on-state help under the label).

= 1.1.75 =
* Quiz Settings toggles and on-state helper text align in a fixed grid (no drifting switches when options open).
* Settings section cards use a tight 12px stack gap so Progression / Display / Results feel attached.
* Course Settings on-toggles and Visual/Code active pills use mint-blue (#98FBCB) instead of black.

= 1.1.74 =
* Standalone Quiz shell keeps Add Quiz visible but disabled (one quiz document — add questions here; create another quiz from Quizzes).
* Quiz/Lesson Settings open without requiring Save or Publish first (reload quiz/lesson from focus/URL when Overview cleared the editor).

= 1.1.73 =
* Quizzes-library Overview stays on the open quiz only (and that quiz’s questions). Attach/Remove lesson does not load the full library or sibling lesson quizzes.

= 1.1.72 =
* Keep Quizzes/Questions/Lessons Overview refresh on the lesson-edit shell (no redirect to the Lessons CPT list; course-linked redirects keep Overview/Settings/Hierarchy query args).
* Remove live Overview list adopt/scope after Add/Remove associations from 1.1.69–1.1.71 (and unreleased follow-ups). Associate/Remove still works; Overview reflects links after reload.

= 1.1.71 =
* After Attach Lesson to Course (or Quiz to Lesson), Overview immediately shows the course’s lessons/quizzes/questions without refresh.

= 1.1.70 =
* Standalone lesson → Attach to Course then Add Quiz updates the lesson/overview quiz list live (uses linked course id).

= 1.1.69 =
* Add/Remove associations update Lesson, Quiz, Question, and Overview views live without a page refresh.

= 1.1.68 =
* WP editor → Mint return keeps Lesson/Quiz/Question entry chrome even when the item is course-linked (no forced Course → Lesson Group shell).

= 1.1.67 =
* After Add to course on a standalone lesson, Remove appears immediately without a page refresh.

= 1.1.66 =
* Standalone quiz shell hides the duplicate Quiz Settings rail button (header already has it).

= 1.1.65 =
* After removing a course from a lesson, keep the lesson editor visible (no blank Lesson builder view).

= 1.1.64 =
* Removing a course from a lesson updates the page in place (no full refresh).

= 1.1.63 =
* Builder nav inactive tabs use a darker ink so Lesson / Quiz / Question stay readable next to the selected tab.

= 1.1.62 =
* Preview stays on Course builder lesson/quiz edit only; standalone/library shells, question editor, and settings/overview/hierarchy hide it. Standalone lesson rail no longer duplicates Lesson Settings.

= 1.1.61 =
* Course builder Overview, lesson-group list, attach, and question editor Edit/Remove use the same compact outline buttons.

= 1.1.60 =
* Course hierarchy Edit / Remove are compact outline buttons instead of text links.

= 1.1.59 =
* Course hierarchy shows mint dashed guide lines beside nested Lesson, Quiz, and Question levels.

= 1.1.58 =
* Course hierarchy uses nested boxes with type labels so group → lesson → quiz → question containment is clearer.

= 1.1.57 =
* Returning from the WordPress editor into a course keeps Course → Lesson Group → Lesson chrome (no forced Lessons library shell).

= 1.1.56 =
* Lesson Group Remove detaches the lesson from the course into the Lessons library.
* Attach to Lesson picker shows lesson title and lesson group on separate lines.
* Opening WordPress question editor saves answer type/options first; return restores the type editor.

= 1.1.55 =
* After removing a question from a quiz, toast notes the quiz stays in the Quizzes library; Quizzes Overview can filter empty quizzes; empty quiz editor copy clarified.

= 1.1.54 =
* After removing a quiz from a lesson or course, stay on the lesson and note that the quiz remains in the Quizzes library (no jump to Quizzes chrome).

= 1.1.53 =
* Attach to Lesson Remove on the Quizzes library quiz editor now detaches the lesson in the database so the association stays cleared after refresh.
* Detaching a question from a standalone (lesson_id 0) quiz now moves it to a library shell instead of no-oping when it was the only question.
* Remove / detach confirm copy matches the current interface (e.g. “Remove this lesson from Quiz?”).

= 1.1.52 =
* Quizzes library Overview lists unattached quizzes (lesson_id 0) and their questions instead of showing an empty linked-only list.

= 1.1.49 =
* Standalone quizzes no longer invent a disposable “New Lesson” host — library quizzes use lesson_id 0 until Attach to Lesson.

= 1.1.48 =
* Keep Lesson → Quiz → Question nav after WordPress editor round-trips; show parent Lesson/Quiz tabs when those parents exist.
* Course Overview Remove detaches items from the course (library keeps them); detached quizzes/questions no longer appear in course overviews.

= 1.1.47 =
* Standalone Quiz → Question uses a Quiz settings / Quiz builder shell (no Course hierarchy); Quiz Settings gets a numbered sections sidebar.

= 1.1.46 =
* Standalone Lesson → Quiz → Question uses a Lesson settings / Lesson builder shell (no Course hierarchy); Lesson Settings gets a numbered sections sidebar.

= 1.1.45 =
* Hide Publish in Mint Builder when a Lesson, Quiz, or Question is already published (including after WP editor Publish).

= 1.1.44 =
* Course Settings student assigner lists learner-role users by default and searches the site directory by name/email.

= 1.1.43 =
* Course Settings sticky sections sidebar with scroll-spy and click-to-section navigation.

= 1.1.42 =
* Course builder shell uses the design header: Mint LMS top bar with Save, course hero card, and icon tabs for Settings, Builder, and Hierarchy (same-page SPA).
* Returning to Course Builder from Settings or Hierarchy restores the last lesson, quiz, question, or overview (URL query args + in-memory/session snapshot).

= 1.1.40 =
* Course Settings, Builder, and Hierarchy switch on the same builder page without a full reload; Settings opens as a panel (?view=settings).

= 1.1.39 =
* Course Builder shows the same Course Settings / Builder / Hierarchy switcher with active states; Builder keeps overview logic, Hierarchy stays on-page.

= 1.1.38 =
* Save changes and Course Settings Save/Publish stay on the page — success toast only, no full reload.

= 1.1.37 =
* Lesson Group lesson rows show a live quiz count next to the status chip (0 Quiz when none).

= 1.1.36 =
* Quiz Publish no longer requires adding a question first. Empty quizzes can go live; attached questions still need an answer type chosen.

= 1.1.35 =
* Trashed lessons no longer leave their quizzes on the course: native WordPress trash cascades quizzes/questions, course quiz lists skip trash hosts, and the builder refuses empty lesson chrome for out-of-tree (trashed) lesson ids.

= 1.1.34 =
* Questions overview Add Question no longer auto-associates with a disposable “New Quiz” shell. Attach stays empty until the author picks a real quiz.
* Question Publish requires question text first — shows “Write your question” instead of a false “Question is published” toast.
* Question hierarchy / Attach always follow the quiz that currently owns the question (live membership), so a stale prior quiz name no longer appears after Edit.

= 1.1.33 =
* Question body stays empty in the WordPress editor until the author writes it (no more auto-filled “New Question” placeholder). Matches LearnDash-style title vs content split.

= 1.1.32 =
* Course builder right rail: Publish button for draft Lesson, Quiz, and Question (same mint Publish control and hover as the header). Status chip moves from Draft to Published after a successful publish.
* Add Question defaults to MCQ (Single Choice) selected so the editor opens immediately (most common LMS pattern).

= 1.1.31 =
* WordPress question editor shows always-visible labels above the title and question text (not only empty-field placeholders), so non-technical authors know which field students see.

= 1.1.30 =
* Question title name is the admin label everywhere: Mint lists, WP Questions table, and the WP editor title (LearnDash-style). The question box text stays in the editor body for students. Existing questions are repaired when you open the list or editor.

= 1.1.29 =
* Question builder: top identity title and “Edit content in WordPress” open the native WordPress editor, same as Lesson and Quiz.

= 1.1.28 =
* Course player lists an unlocked lesson as a link even when that lesson has no text or video yet. A lock icon is only for drip or “finish the previous lesson” locks.

= 1.1.27 =
* After Mark complete, the next lesson in a linear course becomes a link in the curriculum so the learner can open it without reloading.

= 1.1.26 =
* Start Course: enrolled Admin, Instructor, and Manager learn for real (progress saved, locks on). If they are not enrolled, Start Course is a student preview of published lessons with the same locks, and progress, quizzes, and certificates are not saved. Builder Preview still shows drafts with locks off.

= 1.1.25 =
* Students course desk: keep Enrolled / Finished pills on the right when the course title is very long (hero flex no-wrap + title clamp).

= 1.1.24 =
* Students course picker: keep side-by-side layout in WP admin (stack only below 960px); match model card size; progress bar mint-blue `#98FBCB`; compact Across all courses / Recently joined aside.
* Admin CSS enqueue uses `filemtime` for cache-busting so Students UI updates reliably.

= 1.1.23 =
* Students picker denser card spacing pass; version bump for asset refresh.

= 1.1.22 =
* Students picker: prevent course cards overlapping the Across all courses aside (`minmax(0,1fr)` grid + `min-width: 0`).

= 1.1.21 =
* Replace General Sans with self-hosted Inter (SIL OFL); add GitHub source link (Guideline 4) and a readme Privacy section for MCP/external honesty.

= 1.1.20 =
* Ship composer.json (+ lock) through .distignore so staging/wp.org packages that exclude vendor rebuild steps still satisfy Plugin Check.

= 1.1.19 =
* Plugin Check: rewrite readme short description in plain English so language detection passes (no MCP/Claude acronyms in the tagline).

= 1.1.18 =
* Plugin Check: fix strip_tags / suppress_filters / ABSPATH on autoload helpers; keep composer.json in release zip; trim short description; quiet legitimate DB/migration and view-template PCP warnings.

= 1.1.17 =
* wp.org readiness: honest quiz-saving copy (browser tab only); FAQ notes for WooCommerce guest checkout, HTML5-only must-watch video, and mid-quiz save limits.

= 1.1.16 =
* Student path: enforce video must-watch only for HTML5 (fix oEmbed soft-lock), require lesson watch nonce on video-watched REST, check quiz retakes on /start, honor mint_quiz in player with lesson-wide pass gate, remove unfinished materials toolbar copy.

= 1.1.15 =
* Tests: make integration suite explicitly not-in-CI (IntegrationTestCase + tests/README + composer test:integ wrapper); skips without WP PHPUnit scaffold. Debug leftovers re-checked clean (no console.log / var_dump / print_r in product paths).

= 1.1.14 =
* Add `defined( 'ABSPATH' ) || exit` to all `src/**/*.php` class files (wp.org direct-access guard). Keep `src/Api/V1/functions.php` without the guard (Composer autoload.files / CLI). Architecture test no longer treats ABSPATH as a pure-layer violation.

= 1.1.13 =
* PHPStan: add php-stubs/woocommerce-stubs for soft-dep WC; fix non-WC level-6 issues (iterable PHPDocs, dead SectionService progress dep, null compares, AI normalizer shapes). Stan stays local (`composer stan`), not a CI merge blocker.

= 1.1.12 =
* PHPCS: run phpcbf on safe autofixable alignment warnings (array/assignment spacing); 0 errors, residual warnings are intentional DB/nonce cases.

= 1.1.11 =
* PHPCS: fix remaining errors (short ternaries, indent, file comment, uninstall comment).
* Tests: default PHPUnit suite matches CI (architecture + unit); URL stubs for PageSettings unit coverage; integration remains opt-in via composer test:integ.
* QuizStudentQueryInterface: StudentExperienceService depends on interface so player quiz unit test can double without mocking final QuizService.

= 1.1.10 =
* Remove obsolete admin list views/JS, dead Ajax handler, unused Wpdb repos, orphan media accessors, unused UI components, and unused builder helpers. Keep migrations, REST API routes, and live student lesson preview.

= 1.1.9 =
* Fix critical boot: recreate QuizService inside Bootstrap::registerRestApi (undefined $quizService white-screen).

= 1.1.8 =
* Security/reliability: course-scoped student/quiz lists; users API requires search; strip correct answers from student submit; SQL attempt counts; early admin redirects; enrollment gates on all intake; async publish emails; MintLMS caps for certificates; Avada strip only when Fusion active.

= 1.1.7 =
* Settings hygiene: hide unfinished admin toggles (SettingsSurface); server-enforce quiz time limit and video progression; auto-complete when mark-complete is off; write EnrollmentStatus::Completed on course finish.
* Remove dead Extension Registry API stubs (unused mintlms_register_* / Registry/*); keep mintlms_wpdb().

= 1.1.6 =
* Logging: shared MintLMS\Logger routes to wc_get_logger() when available, else WP_DEBUG-gated fallback; remove unconditional error_log().

= 1.1.5 =
* i18n: student lock/outline copy localized at the presentation edge (StudentCopy); regenerate mint-lms.pot.

= 1.1.4 =
* Uninstall: data wipe is opt-in (Settings → Data & uninstall, default off); multisite loops each site; removes WC/product meta and roles when wiping.

= 1.1.3 =
* Quiz: Restart respects retriesAllowed (mirrors server attempt limits); enrolled students keep hasPassedQuiz state on the quiz runner.

= 1.1.2 =
* Student player: locked lessons show reason-specific CTAs (Enroll only when not enrolled; Back to course for progression/drip/expiry).

= 1.1.1 =
* WooCommerce: enroll from purchase via order proof (admin self-purchase of Paid courses works).
* WooCommerce: mark order enrollment processed only when every linked course succeeds (or is already enrolled); failures stay retryable with an order note.

= 1.1.0 =
* Official production packaging release (version continues past internal 1.0.x builds so existing installs are not treated as a downgrade).
* Release zip via `dev/build-release.sh`: `composer install --no-dev`, production autoload, built assets.
* Student lesson player: mark complete, video/attachment, linear progression order fixed.
* Content CPTs not publicly queryable; REST list restricted for anonymous users.
* Per-item publish: drafts stay draft; students only see published course content.
* Quiz points scoring; essay pending grading + instructor Essay grading screen; essay file upload.
* Readme/metadata aligned (Stable tag, Requires PHP 8.2); FAQ updated for MCP-based AI (BYOK keys removed).

= 1.0.605 =
* Essay grading UI/REST polish and PHPCS clean-up for release branch.

= 1.0.604 =
* Internal staging line prior to 1.1.0 packaging.

= 1.0.338 =
* Remove unused `/mintlms/v1/ai/*` REST routes (AI via Abilities / MCP only).
* Course builder and student experience updates.

= 1.0.130 =
* Earlier 1.0.x incremental build.

= 1.0.100 =
* Earlier 1.0.x incremental build.

= 1.0.0 =
* Historical changelog entry from earlier development; the public packaging release is **1.1.0**.

= 0.9.0 =
* Pre-1.0 development builds.

== Upgrade Notice ==

= 1.1.0 =
Production packaging release. Includes student player, publish/draft fixes, points and essay grading, and a working --no-dev release zip. Sites on 1.0.604+ should update to 1.1.0 (not 1.0.0).
