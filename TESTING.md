# Testing Instructions

## 1. Automated smoke test (2 minutes)
With Apache and MySQL running and the demo database imported:
```
C:\xampp\php\php.exe C:\xampp\htdocs\cms\tests\smoke_test.php http://localhost/cms
```
It signs in as guest, student, instructor and admin, requests every major page and AJAX endpoint, checks for HTTP 200/302 with **no PHP warnings, notices or fatal errors**, and confirms that restricted pages return **403** for the wrong role. Expected output ends with `Result: 68 passed, 0 failed`.

> During development the project was also checked with a full-site crawler (369 pages across 4 roles: 0 broken links, 0 PHP errors) and a 71-step end-to-end workflow suite covering every form and AJAX action described below.

## 2. Manual test plan

Re-import `database/database.sql` before a demo to start from clean data.

### A. Guest (not signed in)
| # | Steps | Expected result |
|---|---|---|
| A1 | Open `/cms` | Landing page with live statistics, featured courses and categories |
| A2 | Courses → filter *Web Development* + *Beginner*, sort by *Highest rated* | Filtered, sorted course grid |
| A3 | Open a course | Details, curriculum (locked), instructor and reviews; "Sign in to enroll" |
| A4 | Verify Certificate → enter an ID (Admin → Certificates) | "Valid certificate" with details; a wrong ID shows "No certificate found" |
| A5 | Visit `/cms/admin/index.php` | Redirected to login |

### B. Student — `student@cms.test / Student@123`
| # | Steps | Expected result |
|---|---|---|
| B1 | Sign in | Dashboard with streak, continue learning, charts, recommendations |
| B2 | Browse → enroll in a **free** course | Redirected into the learning player; a notification is created |
| B3 | Try clicking a later (locked) lesson | Lock screen: "Complete the previous lessons" |
| B4 | Click **Mark as complete** on each lesson | Progress bar updates live; the next lesson unlocks |
| B5 | Complete the last lesson | 🎉 modal appears and the certificate is issued |
| B6 | Certificates → **PDF** | A real PDF certificate downloads |
| B7 | Enroll in a **paid** course → checkout (demo payment) | Enrollment saved as *paid* |
| B8 | Quizzes → start a quiz, answer, submit | Timer runs; score, pass/fail and answer review are shown |
| B9 | Assignments → open one → submit text + PDF | Status *Submitted* (or *Late* after the deadline) |
| B10 | Course page → rate 5★ with a comment | Review appears; the instructor is notified |
| B11 | Discussions → new thread | Thread created; the instructor is notified |
| B12 | Heart a course card; bookmark a lesson | Shown under *Wishlist & Bookmarks* |
| B13 | Press `/`, type "sql" | Live global search results |
| B14 | Toggle 🌙 dark mode, reload | Theme persists |
| B15 | Profile → upload a photo, change password | Saved; the new password works at next login |
| B16 | Open `/cms/admin/index.php` | **403 Access denied** |

### C. Instructor — `instructor@cms.test / Instructor@123`
| # | Steps | Expected result |
|---|---|---|
| C1 | Create Course → fill the form + thumbnail | Course created as *Draft*; redirected to the curriculum builder |
| C2 | Add a module, then a **text**, a **video** (YouTube URL or MP4) and a **document** lesson | Lessons listed; reorder with ↑ ↓ |
| C3 | Quizzes → New quiz → add MCQ and True/False questions → Publish | Students are notified |
| C4 | Assignments → New assignment (with attachment) | Students are notified |
| C5 | My Courses → **Submit** | Status *Pending*; admins are notified |
| C6 | Assignments → Evaluate → Grade (marks + feedback) | Student sees the grade and a notification |
| C7 | Quiz → Results | Score distribution and question difficulty charts |
| C8 | My Students → Details | Per-lesson progress, quiz attempts, submissions |
| C9 | Analytics → choose a course | Enrollment, completion, grade and engagement charts |
| C10 | Reports → Course performance → **CSV / PDF / Print** | Files download / print layout opens |
| C11 | Try editing another instructor's course (`courses/form.php?id=2`) | **403** |

### D. Admin — `admin@cms.test / Admin@123`
| # | Steps | Expected result |
|---|---|---|
| D1 | Dashboard | Stats and 5 live charts loaded over AJAX |
| D2 | Courses → *Pending* → **Approve** (or Reject with feedback) | Published (or returned to draft); the instructor is notified |
| D3 | Instructors → *Pending* → **Approve** Lakshmi Pillai | She can now sign in (`lakshmi.p@cms.test / Password@123`) |
| D4 | Students → toggle the status switch | AJAX update; a deactivated user can't sign in |
| D5 | Categories / Departments → add, edit, delete | CRUD works; categories that are in use can't be deleted |
| D6 | Announcements → global announcement for Students | All students are notified |
| D7 | Certificates → **Revoke** | Verification page shows *Revoked* |
| D8 | Reports → each type, change the date range, export CSV / PDF | Correct, filtered data |
| D9 | Audit Logs → filter by action / date, export CSV | Logins, approvals and changes are listed |
| D10 | Settings → turn on **maintenance mode** | Non-admin users see the maintenance page (turn it off afterwards) |

### E. Security checks
| # | Steps | Expected result |
|---|---|---|
| E1 | Six wrong logins in a row | "Too many failed attempts" for 15 minutes |
| E2 | Submit a form after deleting the hidden `_csrf` field (browser dev tools) | Rejected: "session expired or form invalid" |
| E3 | Search for `<script>alert(1)</script>` | Shown as text and not executed |
| E4 | Upload `shell.php` renamed to `.jpg` as an avatar | Rejected (content does not match) |
| E5 | Open `/cms/uploads/submissions/<file>` directly | 403 Forbidden (Apache `.htaccess`) |
| E6 | Forgot password → use the reset link twice | The second use shows "Link invalid or expired" |
