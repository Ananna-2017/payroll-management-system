# 7-Week Academic Roadmap — Verification, Report and Defense

**Student:** ____________________
**Project:** Payroll Management System (CodeIgniter 4 / PHP / MariaDB)
**Start:** Monday, 7 December 2026
**Defense target:** After Week 7 (week of 25 January 2027)
**Daily commitment:** 3–4 hours (adjust to your schedule)

## Assumptions

- The application (Phases 0–8) is already implemented and committed. These
  seven weeks are for **understanding, verifying, documenting, testing and
  defending** it, not for building new features.
- Five working days per week, 35 days total. Dates use Monday–Friday. If your
  institution works Sunday–Thursday, shift each week back by one day; the
  sequence does not change.
- Report target: **10,000–12,000 words** plus appendices. Adjust to your
  university template.
- Public holidays in the period: **16 Dec (Victory Day)**, **25 Dec
  (Christmas)**, **1 Jan (New Year)**. Those days are marked *flex*: do the
  45-minute catch-up or move the task to Saturday.
- Saturday is a buffer day, not a working day. Use it only to catch up.

## How to use this roadmap with your supervisor

1. Keep a **daily log** (template at the end). Send a 5-line update every
   working day: planned, done, evidence, blocker, next.
2. Every **Friday** is a checkpoint: a 15-minute meeting, one feature demo, the
   updated report draft, and the week's evidence folder.
3. Every deliverable goes into a dated evidence folder so you can prove
   progress:

   ```
   evidence/
     week-01/  screenshots/  test-results/  diagrams/  notes/
     week-02/  ...
   ```

4. Write the report **while** testing, not after. Each day has a report task
   and a testing task; the test evidence becomes the report's results chapter.

## Weekly milestones

| Week | Dates | Theme | Report output | Testing output | Checkpoint |
| --- | --- | --- | --- | --- | --- |
| 1 | 7–11 Dec | Orientation and evidence | Skeleton + Ch 1 notes | Baseline suite run | #1: walkthrough |
| 2 | 14–18 Dec | Requirements and Phase 0 | Ch 1–2 draft | Auth/RBAC/audit evidence | #2: Phase 0 demo |
| 3 | 21–25 Dec | Design and Phase 1–2 | Ch 3 draft | Employee + salary evidence | #3: Phase 1–2 demo |
| 4 | 28 Dec–1 Jan | Implementation and Phase 3–4 | Ch 4 draft | Attendance + leave evidence | #4: Phase 3–4 demo |
| 5 | 4–8 Jan | Results and Phase 5–7 | Ch 5 draft | Payroll/tax/payslip evidence | #5: Phase 5–7 demo |
| 6 | 11–15 Jan | Security, backup and discussion | Ch 6 draft | Phase 8 + full regression | #6: release evidence |
| 7 | 18–22 Jan | Final report and defense | Final report + slides | Mock defense | #7: submission |

---

## Week 1 — Orientation, evidence and report skeleton

**Goal:** know the system end to end, collect baseline evidence, and agree the
report structure with your supervisor.

| Day | Date | Main activities | Deliverable / evidence | New skill learned |
| --- | --- | --- | --- | --- |
| 1 | Mon 7 Dec | Start XAMPP, open the app, log in as each role (admin, HR, payroll, employee). Walk every menu. Create the evidence folder and daily log. | Role/page matrix, first screenshots | CodeIgniter/XAMPP workflow; role-based exploratory testing |
| 2 | Tue 8 Dec | Read `PROJECT_STATUS.md`, `README.md` and `docs/`. Build a traceability matrix: requirement → phase → controller/service → test file. | Traceability matrix (spreadsheet or Markdown) | Requirements traceability |
| 3 | Wed 9 Dec | Run `php vendor/bin/phpunit --no-coverage`, PHP lint and `php spark routes`. Record exact output. | Baseline test results (145 tests) | PHPUnit regression runs; reading route/filter output |
| 4 | Thu 10 Dec | Draw the layered architecture (Controller → Service → Model → View) and the ERD from the migrations. Export PNG/SVG. | Architecture diagram + ERD | System design documentation; draw.io/ERD tools |
| 5 | Fri 11 Dec | Draft the report skeleton (chapters, word targets, figure list). **Checkpoint #1:** demo login/dashboard and show evidence. | Report skeleton + meeting notes | Technical writing structure; progress reporting |

---

## Week 2 — Report Chapters 1–2 and Phase 0 verification

**Goal:** write the introduction and requirements chapters, and prove the
security foundation works.

| Day | Date | Main activities | Deliverable / evidence | New skill learned |
| --- | --- | --- | --- | --- |
| 6 | Mon 14 Dec | Write Ch 1: background, problem statement, objectives, scope, significance (800–1,000 words). | Ch 1 draft | Academic writing: problem framing |
| 7 | Tue 15 Dec | Write Ch 2: existing systems, gap analysis, brief literature review (800–1,000 words). | Ch 2 draft | Comparative/systematic review |
| 8 | Wed 16 Dec | *Flex (Victory Day).* Light task: functional and non-functional requirements table plus feasibility (technical, economic, operational). | Requirements table | Requirements engineering |
| 9 | Thu 17 Dec | Verify Phase 0: wrong password, throttle, session cookie, CSRF, role 403, audit rows. Capture each result. | Test evidence sheet + screenshots | Authentication/authorization testing |
| 10 | Fri 18 Dec | Submit Ch 1–2 draft. **Checkpoint #2:** demo login, permissions and audit. | Draft + evidence folder | Presenting security features to a non-specialist |

---

## Week 3 — Chapter 3 design and Phase 1–2 verification

**Goal:** document the design, then prove employee and salary rules.

| Day | Date | Main activities | Deliverable / evidence | New skill learned |
| --- | --- | --- | --- | --- |
| 11 | Mon 21 Dec | Write Ch 3: architecture, layering, design decisions, why services hold business logic. | Ch 3 section 1 | Software architecture writing |
| 12 | Tue 22 Dec | Write Ch 3: ERD and data dictionary (tables, keys, indexes, relationships). | ERD + data dictionary | Database documentation |
| 13 | Wed 23 Dec | Draw use-case and sequence/DFD diagrams for login, employee creation and salary activation. | UML diagram set | UML/DFD modelling |
| 14 | Thu 24 Dec | Test Phase 1: required fields, duplicate code/email, department guards, permissions, deactivation. | Phase 1 test table + screenshots | Boundary and negative testing |
| 15 | Fri 25 Dec | *Flex (Christmas).* Test Phase 2: fixed/percentage components, taxable override, effective dating, overlap rejection. **Checkpoint #3** by note or Saturday. | Phase 2 test table | Business-rule and money testing |

---

## Week 4 — Chapter 4 implementation and Phase 3–4 verification

**Goal:** explain how the system is built and prove attendance and leave.

| Day | Date | Main activities | Deliverable / evidence | New skill learned |
| --- | --- | --- | --- | --- |
| 16 | Mon 28 Dec | Write Ch 4: technology stack, module map, folder structure, request lifecycle. | Ch 4 section 1 | Implementation documentation |
| 17 | Tue 29 Dec | Write Ch 4: key code excerpts (thin controller, service validation, salary calculator) with plain-language explanations. | Annotated code excerpts | Reading and explaining code |
| 18 | Wed 30 Dec | Test Phase 3: daily/monthly attendance, duplicate prevention, CSV preview/commit/export, permissions. | Attendance test table | CSV validation and transaction testing |
| 19 | Thu 31 Dec | Test Phase 4: leave request, approve, reject, cancel, attendance projection, balances. | Leave test table | Workflow/state testing |
| 20 | Fri 1 Jan | *Flex (New Year).* Add Ch 4 screenshots. **Checkpoint #4:** demo attendance and leave. | Screenshot set + notes | Screenshot and evidence curation |

---

## Week 5 — Chapter 5 results and Phase 5–7 verification

**Goal:** turn testing into the results chapter and prove payroll, tax, payslips
and reports.

| Day | Date | Main activities | Deliverable / evidence | New skill learned |
| --- | --- | --- | --- | --- |
| 21 | Mon 4 Jan | Define the test strategy and a reusable test-case table (ID, steps, expected, actual, status). | Test strategy + template | Test design and documentation |
| 22 | Tue 5 Jan | Test Phase 5: calculate, review, finalize, publish, reverse; verify immutability and reconciliation. | Payroll test table | Payroll-domain testing |
| 23 | Wed 6 Jan | Test Phase 6: rule sets, slabs, snapshots, override reason/audit; confirm placeholder cannot apply legal tax. | Tax test table | Tax configuration and safety testing |
| 24 | Thu 7 Jan | Test Phase 7: payslip view/PDF, report pages, CSV injection safety, employee self-service scoping. | Output test table | PDF/CSV output security testing |
| 25 | Fri 8 Jan | Compile Ch 5 result tables and figures. **Checkpoint #5:** demo payroll to payslip. | Ch 5 draft | Evidence-based reporting |

---

## Week 6 — Chapter 6, Phase 8 and full regression

**Goal:** finish the security/release evidence and write the discussion.

| Day | Date | Main activities | Deliverable / evidence | New skill learned |
| --- | --- | --- | --- | --- |
| 26 | Mon 11 Jan | Test Phase 8: security headers, secure cookies, 403/404, audit log read-only, settings audit. | Security test sheet | Web security header testing |
| 27 | Tue 12 Jan | Backup/restore drill: dump, restore to a scratch database, compare counts, document. | Restore report | MySQL backup and restore |
| 28 | Wed 13 Jan | Accessibility and responsive QA: keyboard tab order, skip link, mobile widths, table overflow. | QA checklist + screenshots | Accessibility audit basics |
| 29 | Thu 14 Jan | Full regression, lint, route/permission audit; fix documentation gaps only. | Final regression log | Release verification |
| 30 | Fri 15 Jan | Write Ch 6: discussion, limitations, future work. **Checkpoint #6:** release evidence review. | Ch 6 draft | Critical analysis and honest limitation writing |

---

## Week 7 — Final report, defense and submission

**Goal:** finish the report, rehearse, correct, submit.

| Day | Date | Main activities | Deliverable / evidence | New skill learned |
| --- | --- | --- | --- | --- |
| 31 | Mon 18 Jan | Write Ch 7 conclusion and abstract; finalize references and citations. | Ch 7 + abstract | Concise summarisation |
| 32 | Tue 19 Jan | Assemble and format the report: figures, tables, numbering, table of contents, appendices. | Near-final report PDF | Document production |
| 33 | Wed 20 Jan | Build 10–12 defense slides and an 8-minute script; prepare a 5-minute demo path. | Slide deck + script | Technical presentation design |
| 34 | Thu 21 Jan | Mock defense: rehearse timing, demo, and Q&A; collect feedback and fix weak points. | Mock-defense notes | Defense rehearsal and Q&A |
| 35 | Fri 22 Jan | Final corrections, print/bind/upload, confirm defense date, prepare backup demo video/screenshots. | Submitted report + confirmation | Submission and handover |

**Defense week (from 25 Jan):** one final rehearsal, check the room/laptop,
carry the report, slides on USB and cloud, and a recorded demo in case the live
system fails.

---

## Report chapter plan

| Chapter | Content | Draft by | Target words |
| --- | --- | --- | --- |
| Front matter | Title, declaration, certificate, acknowledgment, abstract, TOC | Week 7 | 500 |
| 1 | Introduction: background, problem, objectives, scope | Week 2 | 1,200 |
| 2 | Requirements and existing systems | Week 2 | 1,200 |
| 3 | System analysis and design: architecture, ERD, UML | Week 3 | 2,000 |
| 4 | Implementation: stack, modules, key code, screenshots | Week 4 | 2,200 |
| 5 | Testing and results: strategy, cases, evidence | Week 5 | 1,800 |
| 6 | Discussion, limitations, future work | Week 6 | 1,400 |
| 7 | Conclusion | Week 7 | 600 |
| Appendices | User guide, security checklist, backup/restore, deployment, code map | Week 7 | — |

**Writing rule:** every claim in the report must point to evidence — a test
result, a screenshot, a file path or a command output.

---

## Testing plan (what to prove)

| Level | What | Where the evidence comes from |
| --- | --- | --- |
| Unit | Money math, tax math, payroll math | `tests/unit/SalaryCalculatorTest.php`, `TaxCalculatorTest.php`, `PayrollCalculatorTest.php` |
| Feature | Auth, permissions, employees, salary, attendance, leave, payroll, tax, payslips, reports, administration | `tests/feature/` |
| Security | CSRF, RBAC, 403/404, headers, cookies, CSV injection, audit redaction | Manual checks + feature tests |
| Data | Backup and restore, row-count reconciliation | `docs/BACKUP_AND_RESTORE.md` |
| Accessibility | Keyboard, skip link, mobile layout | Manual checklist |
| Regression | Full suite before submission | `php vendor/bin/phpunit --no-coverage` |

**Baseline to quote:** the full suite currently passes with **145 tests and
1,021 assertions**.

---

## Daily supervisor update template

Copy this into your log every working day:

```text
Date:
Planned today:
Completed:
Evidence (file / screenshot / test result):
New skill learned:
Blocker or risk:
Next working day:
```

### Sample entry

```text
Date: 2026-12-17
Planned today: Verify Phase 0 authentication and permissions.
Completed: Tested wrong password, throttle, session cookie, CSRF and 403 pages.
Evidence: evidence/week-02/phase0-auth.md + 6 screenshots.
New skill learned: How server-side permission filters differ from hiding menu items.
Blocker: None.
Next: Submit Chapter 1-2 draft and prepare the Phase 0 demo.
```

---

## Weekly checkpoint agenda (15 minutes)

1. **Show** one working feature (2 minutes).
2. **Show** the week's evidence folder (2 minutes).
3. **Show** the updated report section (2 minutes).
4. **State** what is finished, what slipped, and why (3 minutes).
5. **Agree** next week's priority and any changes (3 minutes).
6. **Record** the supervisor's comments in the log (3 minutes).

---

## Defense preparation checklist

- [ ] 10–12 slides: problem, objectives, scope, architecture, database, modules,
      security, testing/results, limitations, future work, conclusion.
- [ ] 8-minute talk rehearsed at least three times.
- [ ] 5-minute demo path scripted; demo accounts and sample data ready.
- [ ] Backup: PDF screenshots or a short screen recording in case the live demo
      fails.
- [ ] Likely questions prepared: why CodeIgniter, why RBAC, how tax is handled,
      why no legal tax values, how reconciliation works, what the tests prove,
      what the limitations are.
- [ ] Report printed/bound and uploaded according to university rules.
- [ ] Arrive early; test projector, laptop, internet and database.

---

## Risk buffer

- If a day slips, use **Saturday morning** (1–2 hours) to catch up; do not skip
  the Friday checkpoint.
- If the report falls behind, protect Chapter 3, 4 and 5 first; those carry the
  most marks.
- If a live demo fails during defense, switch immediately to the recorded demo
  and continue speaking; do not debug in front of the panel.
- Keep the implementation frozen during these seven weeks. Only documentation,
  test evidence and small documentation-related fixes are allowed.

---

## What "done" looks like at the end of Week 7

- Final report submitted and acknowledged.
- Evidence folder complete for Phases 0–8.
- Full test suite green and results recorded.
- Backup/restore, security and accessibility evidence documented.
- Slides and demo rehearsed.
- Defense date confirmed.
