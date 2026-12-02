# ReturnPoint: Campus Lost and Found

## Problem

Students lose phones, ID cards, keys, bags, calculators, and other belongings on campus. When somebody finds something, they may hand it to security, reception, a lecturer, or the cafeteria. Without one shared record, owners ask office to office or give up, and items remain unclaimed even when somebody has them.

## Users

- **Students and staff who lose an item:** search the found register, report a loss, and request a claim check.
- **Finders:** keep an item safe, bring it to the Lost & Found Office, and submit hand-in details.
- **Lost & Found staff:** review physical hand-ins, publish safe descriptions, check ownership, and record returns.

## Solution

ReturnPoint provides one searchable found-items register, a lost-item notice list, and forms for loss reports, claims, hand-ins, and office questions. Linked pages explain what owners and finders should do. Administrators sign in on a separate page to post lost or found items to a shared MySQL register, update records, and mark items returned. The visitor pages remain HTML; PHP handles the secure server API.

## Return process

1. A finder keeps the item safe and notes the general place and date.
2. The finder brings the physical item to the campus Lost & Found Office and submits its hand-in details.
3. Staff inspect and accept it, then add a public-safe entry to the shared register. Private identification clues remain with staff.
4. The owner searches the register or submits a lost report and claim request.
5. The owner visits the office with campus ID and proof of ownership. Staff verify the claim in person and record the return.
6. The owner contacts the office to confirm the current holding period for unclaimed items.

## Finder recognition

Only office-verified physical hand-ins count toward the example digital awards:

- **Good Neighbor:** 1 accepted hand-in and 10 recognition points.
- **Campus Helper:** 3 accepted hand-ins and 25 recognition points.
- **ReturnPoint Champion:** 5 accepted hand-ins and 50 recognition points.

Awards have no cash value. The campus should approve the award levels before real use.

## Website features

The website uses linked HTML pages, CSS, and JavaScript, with a PHP API and MySQL for administrator sign-in and shared lost-and-found listings. It includes search and category filters, forms, tables, ordered process steps, navigation links, an admin item table, item editing and deletion, return status, and CSV export. Student reports, claims, hand-ins, contact messages, and award progress are still browser-only demonstrations and are not sent to the office.
