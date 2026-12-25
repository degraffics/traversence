# Build notes for the support queue mockup (#2487, version 5)

The drawing holds every point from the final reviews (moves 22386 to 22394). What the build still has to do beyond it is two tests (Release & QA, 22394):

- Statuses stay unmixed and in order **after** each status is pressed and each column is sorted, not only as the page opens.
- The test reads the words a person sees on the row, not only its data attributes.
