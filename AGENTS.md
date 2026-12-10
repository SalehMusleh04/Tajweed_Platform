# Tajweed Platform development preferences

- Reuse the existing RTL dashboard design and shared components. Use `ModalDialog` for record details and in-place editing workflows.
- Use `FormFeedback` for form errors. Show the first actionable error in one short sentence, identify the affected field, and keep controls and buttons in place. Avoid empty spacing reserved only for feedback.
- Remove leading and trailing whitespace from ordinary form input and validate whitespace-only required fields. Keep meaningful spaces inside text and preserve passwords verbatim. Reuse `readFormValues` and enforce validation in Laravel.
- Show and accept scheduling times in hours and minutes. Use the existing timezone for the feature and preserve stored data when changing presentation.
- Present approval prerequisites as a dismissible notice when the user begins the relevant action. Provide a shortcut to the existing approval request where appropriate.
- Finish and verify one teacher tab at a time. Wait for the user's approval before moving to the next tab.
