# RSS and Atom collection

## Running
The scheduler runs `gov:collect` every five minutes: up to five due, switched-on sources, highest
priority first. After a failure the wait doubles each time, up to a day. The source list shows when
the scheduler last ran. It needs the server's `schedule:run` cron entry.

## Checking a new source
1. **Test**: fetches and reads the feed, saves no notices, marks the source verified or failed.
2. Check the site's reuse terms yourself. A passing test does not give permission to republish.
3. **Switch on**, then **Collect now** or wait for the schedule.

## Duplicates and changes
A notice is identified by its feed id (else its link) within a source. The same page address, or the
same text of 80 characters or more, from another source is stored as "Duplicate". A changed title or
text makes a new version; earlier versions are kept. Nothing is published.

## Limits
Public `https` only, on the source's own domain; redirects checked again; 3 MB; 20 seconds;
`robots.txt` respected; 50 items a run; feeds with a document type are refused. Text is stored
without HTML. Dates are recorded only when the feed states one (no zone means Korea time).

Official APIs are not connected yet (Milestone 4).
