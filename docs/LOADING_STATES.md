# Loading states

Vue Router owns navigation waiting. The active route stays mounted until the next route resolves. A delayed line tracks the latest attempted route and settles on completion, cancellation or error. A failed route offers a reload link.

Page data loads separately. Dashboard and analytics use summary placeholders, subjects, tasks, learning and notes use rows, and Calendar has a calendar-shaped option. Screen readers receive a short status without reading placeholder shapes. Filtered calendar and task requests abort previous reads. Task refreshes and planner horizon changes keep content available when possible.

Forms use their own pending state. Planning previews announce the actual operation. Axios has a bounded request timeout. Task updates, planner conflicts and milestone loading give a safe recovery path. A Focus retry carries the same saved session identifier.
