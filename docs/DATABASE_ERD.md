# Database ER Diagrams
Extracted from DATABASE_DESIGN.md. Table-level detail lives there.

## 1. Identity & accounts

```mermaid
erDiagram
  users ||--o| individual_profiles : has
  users ||--o{ user_academic_roles : holds
  academic_roles ||--o{ user_academic_roles : ""
  users ||--o{ model_has_roles : "admin roles (spatie)"
  roles ||--o{ role_has_permissions : ""
  permissions ||--o{ role_has_permissions : ""
  users ||--o{ external_identities : links
  users ||--o{ user_consents : gives
  users ||--o{ user_preferences : sets
  users ||--o{ user_sessions : ""
  users ||--o{ blocks : blocks
```

## 2. Membership & certificates

```mermaid
erDiagram
  membership_types ||--o{ memberships : classifies
  users ||--o| memberships : "individual member"
  organizations ||--o| memberships : "org member"
  public_ids ||--o| memberships : "reserves ID"
  public_ids ||--o| membership_certificates : "reserves ID"
  memberships ||--o{ membership_certificates : issues
  certificate_templates ||--o{ membership_certificates : renders
  memberships ||--o{ membership_status_history : logs
  membership_certificates ||--o{ certificate_verifications : "verified by public"
```

## 3. Organizations

```mermaid
erDiagram
  organization_types ||--o{ organizations : types
  organizations ||--o{ organizations : "parent_of"
  organizations ||--o{ organization_identifiers : has
  organizations ||--o{ organization_domains : owns
  organizations ||--o{ organization_departments : contains
  organizations ||--o{ organization_members : "representatives"
  users ||--o{ organization_members : ""
  organizations ||--o{ organization_claims : "claimed via"
  users ||--o{ organization_claims : submits
  organizations ||--o{ organization_affiliations : "people affiliated"
  users ||--o{ organization_affiliations : ""
  organizations ||--o{ organization_relations : relates
  organizations ||--o| journals : "venue profile"
  organizations ||--o| publishers : "publisher profile"
```

## 4. Verification (claim-specific)

```mermaid
erDiagram
  verification_requests ||--o{ verification_claims : contains
  verification_claims ||--o{ verification_evidence : "supported by"
  verification_claims ||--o{ verification_reviews : "decided by"
  verification_claims ||--o{ verification_events : "history"
  users ||--o{ verification_requests : submits
```

## 5. Profiles & academic information

```mermaid
erDiagram
  users ||--|| individual_profiles : ""
  individual_profiles ||--o{ profile_section_visibility : ""
  individual_profiles ||--o{ profile_contacts : ""
  individual_profiles ||--o{ profile_links : ""
  individual_profiles ||--o{ name_variants : ""
  users ||--o{ academic_qualifications : ""
  users ||--o{ professional_experiences : ""
  users ||--o{ professional_certifications : ""
  users ||--o{ awards : ""
  users ||--o{ professional_memberships : ""
  users ||--o{ profile_subjects : ""
  subject_areas ||--o{ profile_subjects : ""
  subject_areas ||--o{ subject_areas : parent
  users ||--o{ profile_research_interests : ""
  research_interests ||--o{ profile_research_interests : ""
```

## 6. Publications, journals & publishers

```mermaid
erDiagram
  publications ||--o{ publication_authors : "author list"
  individual_profiles ||--o{ publication_authors : "linked author (optional)"
  publications ||--o{ publication_identifiers : ""
  publications ||--o{ publication_subjects : ""
  publications }o--o| journals : "published in"
  publications }o--o| publishers : ""
  journals }o--o| publishers : "published by"
  journals ||--o{ journal_issns : ""
  journals ||--o{ journal_editors : "editorial board"
  journals |o--o| organizations : "claimed profile"
  publishers |o--o| organizations : "claimed profile"
  publications ||--o{ publication_claims : ""
  publications ||--o{ publication_corrections : ""
  publications ||--o{ publication_sources : provenance
```
