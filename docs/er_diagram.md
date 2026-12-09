# Entity-Relationship Diagram & Normalization Explanation

## 1. Mermaid ER Diagram

```mermaid
erDiagram
    users ||--o| client_profiles : "has client profile"
    users ||--o| freelancer_profiles : "has freelancer profile"
    users ||--o{ reviews : "writes (reviewer_id)"
    users ||--o{ reviews : "receives (reviewee_id)"
    users ||--o{ disputes : "raises (raised_by_user_id)"
    users ||--o{ disputes : "resolves (resolved_by_admin_id)"
    users ||--o{ platform_settings : "updates"

    service_categories ||--o{ ai_services : "groups"

    freelancer_profiles ||--o{ freelancer_skills : "declares"
    ai_skills ||--o{ freelancer_skills : "tagged on"

    freelancer_profiles ||--o{ freelancer_services : "offers"
    ai_services ||--o{ freelancer_services : "offered in"

    client_profiles ||--o{ projects : "owns"
    ai_services ||--o{ projects : "categorizes"

    projects ||--|{ project_requirements : "specifies"
    projects ||--o{ project_skills : "requires"
    ai_skills ||--o{ project_skills : "required by"
    projects ||--o{ project_status_history : "logs transitions"
    projects ||--o{ proposals : "receives"
    projects ||--o| assignments : "awarded as"
    projects ||--o{ disputes : "subject of"

    freelancer_profiles ||--o{ proposals : "submits"
    proposals ||--o| assignments : "accepted into"

    client_profiles ||--o{ assignments : "contracts"
    freelancer_profiles ||--o{ assignments : "assigned to"

    assignments ||--o{ project_progress_updates : "tracks"
    assignments ||--o{ payments : "settled via"
    assignments ||--o{ reviews : "evaluated by"
    assignments ||--o{ disputes : "referenced in"
```

## 2. Normalization to Third Normal Form (3NF)

The schema eliminates repeating groups (1NF), partial key dependencies (2NF), and transitive non-key dependencies (3NF):

1. **First Normal Form (1NF — Atomic Attributes & No Repeating Groups):**
   - Instead of storing comma-separated skill lists or requirement strings inside `projects` or `freelancer_profiles`, multi-valued attributes are decomposed into separate tables: `project_requirements`, `project_skills`, `freelancer_skills`, and `freelancer_services`.

2. **Second Normal Form (2NF — No Partial Key Dependencies):**
   - Consider the many-to-many relationships `freelancer_skills(freelancer_id, skill_id, proficiency_level)` and `project_skills(project_id, skill_id)`.
   - In `freelancer_skills`, the composite primary key is `(freelancer_id, skill_id)`. The non-key attribute `proficiency_level` depends on the **whole** composite key (how proficient *that* freelancer is in *that* skill), not on `freelancer_id` alone or `skill_id` alone.
   - Skill metadata (`name`, `description`) depends only on `skill_id`, so it resides in `ai_skills` rather than in `freelancer_skills` or `project_skills`, preventing update anomalies when a skill description is edited.

3. **Third Normal Form (3NF — No Transitive Dependencies):**
   - On `projects`, storing both `service_id` and `category_id` would introduce a transitive dependency (`project_id -> service_id -> category_id`) because every `ai_services` row already belongs to one `service_categories` row.
   - By storing only `service_id` on `projects` and joining `ai_services` -> `service_categories` when displaying or filtering by category, changing a service's category cannot leave stale `category_id` values on `projects`.
   - Note on `payments`: `commission_rate` and `commission_amount` are intentionally snapshot-stored on each payment row because `platform_settings.commission_rate_percent` can change over time; storing the rate applied at transaction time is a **time-variant historical attribute** rather than a redundant transitive dependency.
