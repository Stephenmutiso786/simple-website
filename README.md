# ReturnPoint

ReturnPoint is an HTML, CSS, and JavaScript campus lost-and-found website. It gives students one place to search found items and report losses, explains how staff return property, and includes a local demonstration of the admin workflow.

## Open the website

You do not need PHP, MySQL, or a build step. From this folder, start a simple static file server:

```sh
python3 -m http.server 8000
```

Then open <http://localhost:8000>. You can also open `index.html` directly in a browser. Every page is a regular `.html` file and links to the other pages.

## Pages

- `index.html` — welcome page and latest found items.
- `found-items.html` — searchable and filterable campus register, with claim requests.
- `report-lost.html` — lost-item report form.
- `return-item.html` — found-item hand-in form.
- `how-it-works.html` — return and claiming steps, holding-period guidance, and finder awards.
- `contact.html` — office details and contact form.
- `dashboard.html` — local view of reports, hand-ins, and recognition milestones by email.
- `admin.html` — local demo for reviewing hand-ins, claims, reports, and messages; managing found listings; and exporting the register as CSV.

## How the demo works

JavaScript saves the sample register and form submissions in the browser's `localStorage`. The admin page can accept a hand-in, add its listing, approve or decline a claim, mark a found item returned, review a report, and manage listings. Browser storage stays on that browser and site origin; it is not a shared database and does not send forms to campus staff.

The admin page has no login or role security. Do not enter real student data or treat the browser demo as a production system. Real accounts, secure admin permissions, shared records, email delivery, and verified award tracking need a server and database. This version stays HTML/CSS/JavaScript as required for the assignment.

## Return process and finder awards

Finders keep an item safe and bring it to the campus Lost & Found Office. Staff inspect and log the physical item, then publish a public-safe description. An owner searches the register or sends a lost report, submits a claim request, and visits the office with campus ID and proof of ownership. Staff verify the owner in person and record the return. The campus should publish its official holding period and contact information before launch.

Example staff-verified recognition: Good Neighbor after 1 accepted hand-in (10 points), Campus Helper after 3 (25 points), and ReturnPoint Champion after 5 (50 points). These are digital recognition examples with no cash value; the campus should approve the policy. The local demo counts hand-ins accepted in that browser only.
