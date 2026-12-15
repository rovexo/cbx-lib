---
title: Character Set Repair
---

A maintenance job, not a daily screen: it converts CBX's database tables to the character
set current versions expect. Older installations can carry tables from an earlier standard,
which shows up as mangled accented characters and emoji in titles and descriptions.

The screen reports how many tables still need converting and works through them one at a time,
so a large database does not time out. It is safe to re-run and safe to stop — converted tables
stay converted.

**Back your database up first**, and run it when the store is quiet.
