# NUB Classroom Management System

A Laravel 12 app for Northern University Bangladesh. It records every department's class routine room by room, shows which rooms are free at any time, handles room bookings with approval, and gives the VC an analytics dashboard on how rooms are used.

No Node/npm build step is needed. The UI uses Bootstrap 5, Bootstrap Icons, the Inter font and Chart.js from a CDN. It has a responsive sidebar with collapsible groups that remember which ones you left open:

* Dashboard, Live now, Analytics
* Routine
* Rooms
* Teaching hours
* Seat check
* Exams
* Bookings
* Administration

On phones the sidebar becomes a slide-in menu. The sign-in page shows the NUB campus, a classroom building and a computer lab (`public/images/campus/`) as a full-height slideshow under the headline, with the copyright below. The logo (`public/images/nub-logo.png`, also the favicon) is the official white-filled NUB oval, with no circle behind it. On phones the campus photo fills the screen behind a frosted-glass sign-in card.

> **Wording.** On every page a department is called an **Academic Program** ("program" in running text), and the day/evening filter is called **Shift**. Program lists are A–Z. Code, database tables and URLs keep the name `department`.

## Setup (XAMPP)

```bash
composer install
cp .env.example .env        # then set DB_DATABASE=class_monitoring, DB_USERNAME=root
php artisan key:generate
# create the MySQL database "class_monitoring" (utf8mb4) in phpMyAdmin
php artisan migrate:fresh --seed
```

Open **http://localhost/My_Project/Class_Monitoring** (Apache from XAMPP). There is no `/public` in the address:

* the `.htaccess` in the project folder sends every request to `public/`, and
* it blocks direct access to `.env`, `vendor/`, the data files and other private files.

`APP_URL` in `.env` must match that address. `php artisan serve` (http://localhost:8000) still works for development.

The seeder loads the real data in `database/seeders/data/`:

* `rooms.xlsx`: 103 classrooms in TB / MB / Basement, with the Day and Evening department allocation for Fall 2026, plus 44 labs.
* `cse_fall2026.xlsx`: the CSE day routine (416 classes, Sat–Thu). Two Bangla service classes that CSE also lists (COMP 3203, COM 1202) are kept once, under Bangla.
* `ecse_fall2026.xlsx`: the ECSE weekend routine (251 classes, Friday, including odd/even-week labs). A merged cell that runs across the Jumu'ah break (12:10–1:00 and 2:10–3:00 sit side by side in the sheet) is split into two classes, so nothing is shown in the 1:00–2:10 break. The original file had a *Faculty Information* sheet with contact details; it was removed, because only the routine sheet is needed.
* `*_fall2026.csv`: the other routines from the routine zip and the two Textile PDFs. They were PDFs and one image, converted to the flat upload format and checked row by row against the originals (course, section, teacher, room, day and time):

| Department | Classes | Source |
|---|---|---|
| EEE | 78 | EEE day PDF |
| EEEE | 313 | EEE evening PDF (Friday and Wednesday) |
| CE | 32 | CE PDF, day batches (Sat–Thu) |
| ME | 35 | ME PDF, day batches (Sat–Thu) |
| CEME | 119 | CE and ME PDFs, Friday diploma batches (sections `CE-…` / `ME-…`) |
| BTX | 145 | BTX.pdf. "Saturday & Sunday" and "Monday & Thursday" blocks: a class runs on both days unless the cell names one day |
| EBTX | 238 | EBTX.pdf. The grid has no day per row; it is loaded as Friday, the only day where it clashes with no other routine |
| BBA | 196 | BBA teacher routine PDF: Sunday & Tuesday and Monday & Wednesday blocks; columns marked *Only Sunday* / *Only Tuesday* run on that day only |
| MPHARM | 9 | M.Pharm routine image: Friday classes in 625/626 (MB); Thesis and Non-thesis groups of a batch share one class. Saturday is online and not stored |
| LLB | 166 | LLB PDF |
| LLM | 7 | LLM PDF |
| ELL | 258 | ELL PDF |
| BANGLA | 94 | Bangla image |
| BPH | 124 | Pharmacy PDF |

* `eeee_saturday_labs.json`: the EEE evening Saturday labs. They run on listed dates only, so they are stored as 39 approved bookings rather than weekly classes.

In total, 2,481 weekly classes are loaded.

### Room allocation corrections

`rooms.xlsx` gives a few room-shifts to a department that never teaches there, or to nobody. The seeder (`DatabaseSeeder::ALLOCATION_FIXES`) reassigns them to the department that uses them every week: 621 (MB) day to CE, 626 (MB) day to ME, B016 (MB) day to CE, 106 (TB) day to BTX and evening to EBTX, 625 (MB) evening to M.Pharm, 208 (MB) and 111 (TB) evening to EEEE, and 106 (MB) evening to LLM. Rooms that two departments both use are left as the sheet has them. The reason is stored in each allocation's note.

### Activity log (Super Admin only)

Administration → **Activity log** (`/admin/activity`) lists who did what and when: sign-ins, sign-outs and failed sign-ins, and every create, change and delete of classes, bookings (approve / reject / cancel), class cancellations, exams, rooms, room allocations, departments, users, semesters and time slots. A change keeps the old and new value of each field; a delete keeps what was deleted. Passwords are never written: a password change shows as "(changed)". A routine upload is one line ("Imported routine … : 196 classes"), and so is a roll-back or a whole-routine delete. The page filters by text, user, action, item and dates, and exports CSV. Seeding is not logged. Nobody else, not even ACAD or the VC, can open it.

### Hours that are counted

* Day departments: Saturday–Thursday, the six day slots (8:00 AM – 5:20 PM).
* Evening departments teach one day a week, on Friday. Their hours are Friday's slots without the break, up to the counting limit (below). ECSE: 42 rooms × 6 = 252.
* The whole-university capacity card counts the two apart:
  * **Day shift**: Saturday–Thursday, 147 rooms × 6 days × 6 slots = 5,292.
  * **Evening programs**: Friday, 147 rooms × 6 slots to 6:50 PM = 882, plus 39 Friday room-slots after 6:50 PM where a class is held = 921.

  The Shift filter keeps one part: "Day" leaves Friday out, "Evening" leaves the Sat–Thu day slots out.
* **Counting hours (Super Admin → Administration → Counting hours).** The evening programs' Friday is counted until **6:50 PM** (end of Evening 1) by default; Super Admin can choose 8:20 PM (Evening 2) or 9:30 PM (Evening 3). Slots after the limit are not part of the total; only where a class is held after it is that one room-slot added (as used, never as idle). The capacity card says so: "+ 39 after 6:50 PM: only the room-slots where a class is held". Evening programs:

  | Counted until | Room-slots |
  |---|---|
  | 6:50 PM | 147 rooms × 6 Friday slots = 882, + 39 = 921 |
  | 8:20 PM | 147 × 7 = 1,029 (no class runs after 8:20 PM) |
  | 9:30 PM | 147 × 8 = 1,176 |

  With 6:50 PM, ECSE has 252 room-slots, 49 idle. The change is written to the activity log. Routines, free-room search and bookings are not affected.
* Saturday–Thursday after 5:20 PM is not counted at all, like a break: neither idle nor used. Evening programs teach only on Friday, so a routine class there (EEEE on Wednesday evening, LLM on Saturday until 6:00 PM) stays in the routine but is left out of capacity.
* The Friday Jumu'ah break (1:00 – 2:10 PM) is not a slot: Friday's Slot 4 is left out of every capacity figure, for every department and for the whole university (147 rooms × 42 room-slots a week, plus the Friday room-slots after 6:50 PM that are used). Breaks are listed in `App\Support\Breaks`.

In a department's heatmap, cells outside its hours are grey ("not its hours") and the break is hatched; neither is counted as used or idle.

**Shift filter.** "Evening" shows the evening programs' hours: Saturday–Thursday from 5:30 PM plus all of Friday, so Friday's day slots stay in the heatmap and the totals; the Sat–Thu day slots are greyed ("day hours") and not counted. Under every heatmap that has a Friday, a line gives Friday's free room-slots until 6:30 PM (Slot 1 – Evening 1) and after 6:30 PM (Evening 2 – 3).

**Rooms not counted.** A room can be marked as not a teaching room (Rooms → edit → untick "Teaching room"). It stays in the room lists but belongs to no department and is left out of every capacity and idle figure.

**Removed room.** 411 (MB), the NCPC-ICPC contest lab, is not a classroom and is removed from the system (it had no classes): the seeder skips it and a migration deletes it from an existing database. The university has 147 rooms and CSE 35 (28 classrooms, 7 labs).

**Booking hours.** Saturday–Thursday the university day ends at 5:20 PM: a room can be booked only until then, and the free-slot report shows that day's evening slots in a separate "after working hours" card (routine classes running and rooms empty) instead of as free rooms. On Friday the evening slots can be booked too, and the report shows the Jumu'ah break as a break row. The rule is in `App\Support\Hours`.

### Classrooms, labs and core hours

The capacity card counts classrooms and labs apart: each tile shows the split, a table gives rooms, room-slots, used and idle for classrooms, labs and all rooms, and the department table has idle-classroom and idle-lab columns. A toggle, **All slots / Without first & last slot**, recounts everything without the first and last slot of each day in the department's hours (8:00 and 4:00 for a day department). For CSE this gives 434 idle of 840 room-slots, or 353 of 672 on classrooms alone.

**Find a free room** calls a room *free* only when it is empty for the whole time asked. Over a long time few rooms qualify: on Friday 25 Dec 2026, 8:00 AM – 6:50 PM, only 107 (TB) and 314 (TB) of 105 classrooms are empty all day, with 811 classes that day. For a time longer than 1h 30m the page therefore also lists the rooms **free for part of the time**: how long each is free, and from when to when (gaps of 30 minutes or more), most free time first.

Free-room lists show classrooms and labs apart: Live now has "Free classrooms right now" and a separate "Free labs right now" card, Find a free room lists free classrooms first and free labs in their own card, the free-slot report has free-classroom and free-lab columns and lists, and the room timetable footer has a row for each.

### Why idle capacity is high

Idle is counted only on each department's own rooms and hours, so it shows free hours in the published routine, not missing data. The capacity card has a "Where is the idle?" breakdown by time slot and by day. For example, CSE uses 35 rooms but its routine has one class at 8:00 and eight at 4:00, and Wednesday and Thursday carry about a third of Monday's load. The evening departments (ECSE, EEEE, EBTX, CEME) teach almost only on Friday, so their Saturday–Thursday evening hours are empty. INSTITUTE had no routine in the files.

Not stored, because the source gives no room: online classes (the Pharmacy Thursday routine, M.Pharm Saturday, CE/ME online sections), three EBTX cells with room `R#000`, Pharmacy P-3132 and P-4253 labs, and EEE 4142 (room "---").

Room labels `SB 011`, `SB 015`–`SB 018` in the CE/ME routines are the basement rooms B011, B015–B018; `SB 07 Engr. Workshop` is SB007A. Two rooms named by the routines are not in the room list, `111 (TB)` (EEE evening) and `106 (MB)` (LLM). They were created automatically and need their capacity set in *Admin → Rooms*.

The remaining room clashes reported in Analytics come from the routines themselves:

* combined classes: CE and ME HSC sections sharing one room (for example MATH 1121 and MATH 1101 for section 1C), EBTX regular and O-batch sections taught together;
* two Bangla classes in room 318 (TB) on Wednesday at 1:00 and 2:30;
* BTX room 206 (TB) on Monday and Thursday at 1:00 (CHE 1206 lab and FTEX 4105);
* room 626 (MB) on Friday: M.Pharm 2A (PHT 5204, 5205, 5203, 5201) overlaps CEME CE-1B / ME-1B classes (7 overlaps);
* room 302 (TB) on Sunday at 11:00 and 1:00: BBA (MKT 4102-A, BUS 2123-B, *Only Sunday*) and BTX (ME 3107, ME 2101) both list it;
* EEE room 303 (MB) on Sunday 2:30 and an ELL pair in B008 on Sunday 1:00.

### Teaching hours

**Teaching hours** (`/teaching-hours`, sidebar under Analytics; department heads see their own departments) reports from the routine how much each department teaches.

**How hours are counted**
* Hours are per week. A lab held only in odd or even weeks counts half its length.
* Every section's class counts. *Room hours* count a room once when sections sit together.
* Semester hours = weekly hours × teaching weeks. The weeks come from the semester dates (15 for Fall 2026); a filter can change them.

**What the page shows**
* The week's total, theory and lab hours, semester hours, and courses and sections.
* Highlights: most teaching, highest lab share, longest theory class, most evening hours.
* A department table, alphabetical with a rank by hours. For each department it gives:
  * classes a week;
  * total, theory and lab hours, and the lab share;
  * semester hours;
  * theory and lab courses, and sections;
  * hours per course;
  * how long one theory class and one lab are (the most common length in the routine);
  * busiest day, evening hours and rooms.
* **Per class:** how long one theory class and one lab are for each department, with every length and how many classes a week have it. For example, CSE theory classes and labs are both 1h 20m.
* Hours by department and day.
* Hours by time slot, theory and lab.
* How long classes are.
* Hours by building and room type.
* Course-wise hours: kind, sections, theory, lab, total, per section, semester and days. Each course also shows **per class** for theory and lab: how long one class is, the times in the routine, and how many classes and hours one section gets a week. For example, CSE 3124 has theory classes of 1h 20m, twice a week per section, so 2h 40m a week.

**Filters:** search, academic program, shift (day or evening), class type (theory or lab), day, building, room type and teaching weeks.

**Export Excel** writes four sheets: departments, courses (with per-class length, times and per-section hours), hours by day and hours by time slot.

**Fall 2026 numbers**
* The routine has 3,180 class hours a week: 2,698 theory (85%) and 482 lab (15%). Over 15 weeks that is 47,701 hours.
* CSE teaches the most, 554h 40m a week (17%). EBTX has the highest lab share (37%).

### Seat check (registered students vs. seats)

The **Seat check** menu compares the number of students registered in each section with the seats of the room the class is held in.

* **Room fit analysis** (`/seat-check`, every role; department heads see their own departments) marks every class in the routine:
  * red *Overloaded*: more students than seats;
  * amber *Full*: 90–100% of the seats taken;
  * green *Fits*;
  * grey *No data*: no count uploaded, or the room has no seat number.

  Classes held together in one room at one time (combined sections, two lab groups) add up. Filters, the same on both analysis pages:
  * search (course, section, teacher, room);
  * department, and day or evening programs;
  * day and time slot;
  * building, room type and one room;
  * status, including *Underused* (fits, under 50% of the seats used).

  Above the lists a strip shows the **seat-fit score** (the % of checked room-times with a seat for everyone, graded A ≥ 90, B 75–89, C 60–74, D under 60), the average fill, the underused count, and the best and the weakest department. The department table gives each department's score and rank; the room table lists the most crowded rooms first.
* **Detailed analysis** (`/seat-check/report`, same filters):
  * a department scorecard (alphabetical, with rank) and a ranking list. Only departments with their own list are ranked; ties go to fewer students without a seat;
  * a day × time-slot grid of overloaded / checked room-times. A cell opens those classes;
  * how full the rooms are, as % bands per department, with a table view;
  * buildings and room types;
  * the courses that do not fit, with each section's students;
  * big rooms (40+ seats) less than half filled, and which overloaded class at the same time would fit there.
* **Overloaded classes and where to move them** gives each overloaded class one plan, tried in this order:
  1. **A free room at the same time.** It must be the same kind (lab or classroom) and have enough seats. The department's own rooms come first, then the same building, then the smallest room that fits. Rooms are handed out largest overload first, so no room is offered twice. When the room is free only because the plan moves another class out of it, the row says so.
  2. **A swap** with a class in a bigger room whose students fit in this room.
  3. **Another time.** A standard slot when a big-enough room is free and the batch and the teacher have no other class. The same day comes first. Evening programs stay on Friday; day programs stay on Saturday–Thursday until 5:20 PM.
  4. **Splitting the section**, when nothing else works. The row gives the biggest room free at that time.
* **Matching a routine section to the registration list** (same department and course):
  * `2A (A,B)` and `1(O)` mean the groups in brackets;
  * `7A` means section A;
  * `8AB` means its last letter;
  * `1` and `10ATEX` mean the whole course.

  A course with one registered section always matches that section. A section missing from the list shows as *No data*, with the reason.
* **Registered students** (`/seat-check/students`, Super Admin, ACAD and department heads for their own departments) adds, changes and removes one section at a time. The form suggests the department's course codes from its routine and list. Typing `cse3124` becomes `CSE 3124`, and letters are made upper case. For the chosen course it shows the title, the routine sections, the registered sections with their numbers, whether the section is already listed, and close codes when the code is not found.
* **Bulk upload students** takes an Excel or CSV file. It reads either the template's columns (`department, course_code, section, course_title, students, teacher`) or the registration sheet's own headers ("Course Code", "Section", "No. Of Student", "Teacher"). It can replace a department's whole list. Bad rows are skipped and listed.

Every change starts the analysis afresh; results are cached in files until classes, students, rooms or allocations change.

The seeder loads the Fall 2026 lists of four programs: CSE, ECSE, BTX and EBTX, with 1,016 sections and 30,460 students. They come from the "Course-wise Number of Registered Students" sheets; each course total was checked against the sheet. With these lists the overall seat-fit score is 78% (B). The departments rank BTX 95%, ECSE 76%, CSE 76% and EBTX 72%. Across 1,037 room-times the check finds:

| Result | Room-times |
|---|---|
| Overloaded | 233 |
| Full | 232 |
| Fits | 572 |

1,568 students have no seat in the overloaded rooms. For example, BANG 1101 section 6B has 64 students in 702 (MB), which has 35 seats.

The move plans for the 233 overloaded room-times:

| Plan | Room-times |
|---|---|
| A free room at the same time | 92 |
| A swap | 36 |
| Another time | 37 |
| No room big enough at any time (split the section) | 68 |

## Accounts created by the seeder (password: `password`, change it after the first login)

| Role | Email | Can do |
|---|---|---|
| Super Admin | admin@nub.ac.bd | Everything: users, departments and colours, time slots, semesters, rooms |
| ACAD | acad@nub.ac.bd | Routines of every department, semesters, rooms and allocation, approve department bookings, book rooms for a department |
| Vice Chancellor | vc@nub.ac.bd | The full analytics dashboard (read-only) |
| Dean / Head / Coordinator | cse@, eee@, textile@, ceme@, bba@, law@, ell@, bangla@, pharmacy@, institute@ (all @nub.ac.bd) | Their own departments' routine (manual entry and bulk upload), book rooms, approve ACAD bookings made for them |

**Nothing is public.** Every page, including Find Free Room, Timetable and the reports, requires signing in. Opening any address without a session goes to the sign-in page.

## Features

* **Department rooms** (*Rooms → My department rooms*; for ACAD and the super admin, *Assign rooms to depts*): each department sets which classrooms and labs are its own, for the day and evening shift of the current semester.
  * Department heads can take a room that nobody holds and release their own rooms. A room that belongs to another department cannot be taken; ACAD has to move it.
  * ACAD and the super admin can give any room to any department, including moving it from one department to another.
  * The page shows each room's seats, type and owner, and how many of the department's classes already run there, which helps when choosing.
  * Ownership shows everywhere: a coloured department tag (🌙 for the evening shift) next to the room in the timetable, Find free room, the room page and the allocation report.
* **Each department sees its own analysis.** A department head's dashboard, analytics, CSV exports, department report (and teacher load, when switched on) show only their own department(s), measured against their allocated rooms. ACAD, the super admin and the VC see the whole university and can pick any department.
* **Classroom allocation** (*Room allocation* in the menu, and a summary on the dashboard): for each department, the number of classrooms it holds (day and evening), its labs and seats, and the list of its rooms by building.
* **Add classes** (many at once): a spreadsheet-like grid that shares one semester and department.
  * Pick a slot to fill the start and end times.
  * The room list marks each room ✓ free or ✗ busy (with which class) for that row's time, and lists the department's own rooms first.
  * Every row is checked live: a taken room blocks saving, and a busy teacher or section shows a warning. Rows are also checked against each other.
  * Rows can be duplicated, removed, or pasted straight from Excel or Google Sheets. Pasted rows accept *Slot 3*, *1:00 PM*, *401 MB* and similar.
  * All rows are saved together or none are.
* **Routine viewer**: one routine seen six ways, each as a weekly grid (days × slots) or a list, with print and Excel export (grid and list sheets):
  * by department;
  * by section or batch (the students' routine);
  * by teacher;
  * by room;
  * by course (optionally across all departments);
  * by day.
* **Idle capacity** (dashboard, analytics and department report): total room-slots a week, how many are used and how many sit idle, as tiles and a bar with a colour key.
  * A department head sees their allocated rooms × their shift hours (day: Sat–Thu day slots; evening: Friday), split into used by them, used by other departments, and idle.
  * ACAD, the super admin and the VC see the whole university (every room × 7 days × every slot) and a table of idle room-slots per department.
* **Filters on every portal** (dashboard for ACAD/admin and department heads, analytics for the VC, department report): department, period, building, room type and shift (day or evening slots).
  * *Period*: *Typical week* (the routine pattern) or real dates: one date or a from–to range, with quick buttons for today, this week, next week, this month and the whole semester.
  * With dates, every room-slot on every date is counted: that week's odd/even labs, minus classes cancelled for the date, plus approved bookings and exams. The capacity card, a date × slot heatmap and a *Date by date* table (classes held, cancelled, bookings, exams, used and idle) follow the filter.
  * A department head is always kept to their own department(s).
* **Slot traffic** (every routine grid): each slot header shows how many classes it holds in what is shown. The busiest slot is red (85% of the top count or more), medium slots are blue (half the top or more), the rest green.
* **All departments (master routine)** (*Routine viewer → All departments*): every department's classes merged into one grid, rooms down the side and slots across, for any day and building. Empty cells are idle rooms; a red outline marks two classes in one room. *Excel* downloads the whole week: one sheet per day, a colour key and the full merged class list.
* **Colour keys**: every page that uses colour (heatmaps, timetables, routine grids, find-room, live now, allocation, levels, capacity bars) explains it in a *Colour key* line.
* **Live now**: the classes running at this moment with their progress, what starts next, free rooms by building, and today's cancellations and bookings. It refreshes every minute, and any date and time can be inspected.
* **Exam routine** (*Exams → Exam routine*): mid-term, final, class-test, lab and make-up exams by date, time and room.
  * *Add exams* is a multi-row form: date, start and end, course, title, section, room, students, invigilators. Duplicate a row to seat one course in several rooms.
  * Checks when saving:
    * a room cannot hold two different exams at once, or an exam during an approved booking;
    * a section cannot sit two exams at once;
    * a regular class in the room blocks the exam, unless *cancel regular classes* is ticked, which cancels those classes for that date (reason: exam).
  * Warnings: an invigilator on duty in two rooms at once, and more students than the room seats.
  * The list is grouped by date, with filters (exam type, department, date range, section, course or invigilator), an issue panel, Excel export and print.
  * An exam occupies its room for that date. Find free room, the timetable (amber chip), Live now and bookings all respect it.
  * Department heads manage their own department's exams; ACAD and the super admin manage all; everyone signed in can view.
* **Teacher-wise load** (hidden; set `FEATURE_TEACHER_LOAD=true` in `.env` to show it under *Exams → Teacher load*): one row per teacher, using the initials in the routine within each department. It shows:
  * contact hours a week (odd/even-week labs count as half; a class shared as `TAS/MLK` counts for both teachers);
  * classes, theory and lab, courses and sections;
  * hours on each day (Sat → Fri) as a heat strip, and the busiest day;
  * the longest back-to-back run (gaps of 15 minutes or less);
  * evening classes, teaching clashes, exam invigilation duties and cancelled classes.

  Each teacher gets a load band: **Overload** above the maximum hours (default 18), **High** above 80% of it, **Normal**, or **Light** below the minimum (default 6). Both limits can be changed on the page. The list can be filtered by department, teacher or course and band, and sorted by any column. Clicking a teacher opens their weekly routine. It exports to CSV.
* **Class cancellations** (*Cancelled classes* in the menu; also the ✕ on a class in the timetable for a date, or the calendar-✕ button in the class schedule):
  * ACAD can cancel any department's classes. A department head or coordinator can cancel only their own department's classes.
  * Choose a date, tick the classes and give a reason (faculty leave, holiday, exam, event, rescheduled, other). ACAD can choose *All departments* to cancel a whole day, for example a holiday.
  * On that date only, the class disappears from the room and the slot shows as **free**. The room can then be found in *Find free room* and booked. On every other date the class runs as usual.
  * *Restore* puts the class back. Restoring is refused if the room has been booked for that time in the meantime.
* **Find a free room** for a date or a weekday and a slot or custom time, filtered by building (TB / MB / Basement), room type and seats. When you search by date, approved bookings and the odd/even teaching week are taken into account.
* **Timetable**: a grid of rooms × time slots for each day. Classes are colour-coded by department, bookings are dark, and free cells are striped green.
* **Free-slot report**: for each slot of a day, the list of free rooms. It can be printed or saved as PDF.
* **Room page**: one room's weekly routine, its utilisation, its allocation and its upcoming bookings.
* **Department report**: a department's routine by day, its rank, its score and its allocated rooms.
* **Analytics (VC dashboard)**:
  * a day × slot heatmap
  * how often each slot is used (High / Medium / Low / Idle)
  * classes in session per hour
  * utilisation per day
  * a department performance ranking
  * a department × slot table
  * building utilisation
  * the most and least used rooms
  * room and faculty clashes
  * booking statistics

  Everything can be exported to CSV.
* **Semesters**: Spring, Summer and Fall. You can create a new semester and copy the room allocation from an earlier one, and you can switch between semesters from the navigation bar.
* **Routine entry**:
  * manual entry, which warns about room clashes
  * bulk upload of `.xlsx` / `.csv` in three layouts:
    1. CSE-style grid: day blocks, then Course / Section / Faculty for each slot.
    2. ECSE-style period grid: cells like `CSE 4351-9B #FZA`. Merged cells become longer classes, and Odd/Even rows become odd/even-week labs.
    3. Flat list (*Routine → Bulk upload → Download template*).

  Each upload shows a report of anything it skipped and any clash it found, and it can be rolled back.
* **Bookings**:
  * A department requests a free room; ACAD approves it.
  * ACAD books a room for a department; the department approves it.
  * Requests are handled first come, first served. A later request cannot be approved while an earlier overlapping request is still waiting, and approving one request rejects the others that overlap it.
  * A booking cannot overlap a scheduled class or an approved booking.

### What the analytics show

**Department filter.** Pick a department at the top of Analytics, or in the heatmap's own dropdown, and every section shows only that department. Percentages are then measured against the classrooms allocated to that department:

* *CSE, Monday Slot 3: 34 / 36 = 94.4%* means CSE holds 34 classes in that slot, out of its 36 allocated rooms.
* A department with no allocation is measured against the rooms it uses.
* Classes held outside its own rooms can push a slot past 100%; those cells are outlined.
* Department rank and clashes still compare against the whole university.

The same heatmap, with the same department dropdown, appears on:

* the dashboard (department heads see their own department first);
* each department report.

The CSV exports follow the filter.

* University utilisation, peak and quietest times, a day × slot heatmap, an hourly profile and utilisation by day and by building.
* Department ranking (score, use of own rooms, clashes) and a department × slot heatmap. Each department's highest slot is marked ▲ and its lowest used slot ▼.
* **Department slot frequency** table, one row per department:
  * its highest and lowest slot (with class counts) and its unused slots;
  * its busiest and quietest day;
  * its morning / afternoon / evening split;
  * its lab share, average class length and classes per day;
  * its number of cancellations.
* **Department detail** (pick a department): its own day × slot heatmap, the faculty with the most classes and the rooms it uses most.
* **Cancellations**: counts by reason, by department (with a cancellation rate) and by slot.
* The most and least used rooms, room and faculty clashes, and booking statistics.

### How the analytics are calculated

* A **room-slot** is one room in one standard slot on one day. The slots are set in *Admin → Time slots*. A class counts in a slot when it covers at least 15 minutes of it. Odd/even-week labs count as half.
* **Department score** = 60% × *use of own rooms* + 25% × *share of its classes held in its own rooms* + 15% × *share of its classes with no clash*.
* **Use of own rooms** is the share of the slots in the department's allocated rooms, within its shift, in which the department holds a class. The day shift is Sat–Thu day slots. The evening shift is Friday.

## Adding or replacing a routine

A department can enter its routine in the Excel template, or upload an Excel file in the CSE grid or ECSE period layout. Ticking *replace* swaps out the department's previous routine for that semester.

## Tests

```bash
php artisan test   # uses the MySQL database "class_monitoring_test"
```

The 48 feature tests cover:

* the login-only access rules, and every role's pages;
* importing the real routines and rolling an upload back;
* clash checks for single and multi-row class entry;
* the booking workflow (FCFS, ACAD ↔ department approval);
* cancellations freeing a room for one date;
* the routine viewer and its exports;
* the exam routine (room blocking, auto-cancelling classes, permissions);
* the teacher load report;
* the analytics department filter (percentages out of the department's allocated rooms);
* departments setting their own rooms, and department heads seeing only their own analytics;
* the teaching hours report (hours, half-weight alternate-week labs, filters, export);
* the seat check: section matching, overloaded rooms, move plans that never give one room twice, department ranking, filters, course suggestions, adding and bulk-uploading registered students.

## Project layout

| Path | What it holds |
|---|---|
| `app/Services/AvailabilityService.php` | Which rooms are free or busy on a weekday or date: classes, cancellations, bookings, exams |
| `app/Services/AnalyticsService.php` | All analytics numbers (utilisation, frequency, rankings, cancellations) |
| `app/Services/BookingService.php` | Booking rules: FCFS, approvals, conflict checks |
| `app/Services/RoutineImporter.php` | Excel/CSV routine import (grid, period and flat layouts) |
| `app/Services/TeachingHoursService.php` | Teaching hours per department, course, day and time slot, theory and lab |
| `app/Services/SeatCheckService.php` | Seat check: registered students vs. room seats, and the move plan for overloaded classes |
| `app/Services/ConflictChecker.php` | Room, teacher and section clash checks for class entry |
| `app/Http/Controllers/` | One controller per area: routine, schedules, exams, faculty load, cancellations, bookings, reports, analytics, admin |
| `resources/views/` | Blade views; `layouts/app.blade.php` holds the sidebar layout |
| `public/css/app.css` | The theme (no build step) |
| `database/seeders/data/` | The Fall 2026 rooms, routines and registered-student counts that the seeder loads |

## Security notes

* Every seeded account uses the password `password`. Change them, or create real accounts and delete the demo ones, before using this anywhere other than a local machine.
* `.env` is not committed; copy `.env.example` and set your own database credentials and `APP_KEY`.
