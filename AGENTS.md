# Tajweed Platform development preferences

- Reuse the existing RTL dashboard design and shared components. Use `ModalDialog` for record details and in-place editing workflows.
- Keep dashboard cards content-sized, particularly for empty and loading states. Avoid stretching a short card to match a taller neighbor when that creates unused space.
- Use one gap for neighboring cards within a dashboard and align columns at the top. Keep padding and action heights consistent across comparable cards.
- Use `FormFeedback` for form errors. Show the first actionable error in one short sentence, identify the affected field, and keep controls and buttons in place. Avoid empty spacing reserved only for feedback.
- Remove leading and trailing whitespace from ordinary form input and validate whitespace-only required fields. Keep meaningful spaces inside text and preserve passwords verbatim. Reuse `readFormValues` and enforce validation in Laravel.
- Show and accept scheduling times in hours and minutes. Use the existing timezone for the feature and preserve stored data when changing presentation.
- Show newly inserted records first in dashboard tables. Apply the default order before pagination and keep explicit sort controls and calendar sequences functional.
- Present approval prerequisites as a dismissible notice when the user begins the relevant action. Provide a shortcut to the existing approval request where appropriate.
- Keep verification document upload separate from approval submission. Save files in the upload dialog and submit the saved batch from the verification section.
- Finish and verify one teacher tab at a time. Wait for the user's approval before moving to the next tab.
