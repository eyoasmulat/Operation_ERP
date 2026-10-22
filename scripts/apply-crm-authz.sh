#!/usr/bin/env bash
# Run from the project root on a CLEAN git tree, then review `git diff`.
set -euo pipefail

[ -d app/Models ] || { echo "Run from the Laravel project root."; exit 1; }

echo "1/4 Models: implement AccessControlled + use HasCrmAccess"
for m in Lead Contact Organization Customer Opportunity Activity CrmTicket; do
  f="app/Models/$m.php"
  [ -f "$f" ] || { echo "  missing $f"; exit 1; }
  if grep -q 'HasCrmAccess' "$f"; then echo "  $m already patched"; continue; fi
  perl -0pi -e '
    s/^namespace App\\Models;\n/namespace App\\Models;\n\nuse App\\Authorization\\AccessControlled;\nuse App\\Models\\Concerns\\HasCrmAccess;/m;
    s/(class '"$m"' extends Model)(\s*\{)/$1 implements AccessControlled$2/;
    s/(class '"$m"' extends Model implements AccessControlled\s*\{\n)/$1    use HasCrmAccess;\n\n/;
  ' "$f"
  grep -q 'use HasCrmAccess;' "$f" || { echo "  could not patch $m: edit it by hand (see AUTHZ.md)"; exit 1; }
done

# Organizations have no assigned_to_id; client tickets are "owned" by their creator.
grep -q 'crmAssigneeColumn' app/Models/Organization.php || perl -0pi -e 's/(    use HasCrmAccess;\n)/$1\n    public static function crmAssigneeColumn(): ?string\n    {\n        return null;\n    }\n/' app/Models/Organization.php
grep -q 'crmOwnerColumn' app/Models/CrmTicket.php || perl -0pi -e 's/(    use HasCrmAccess;\n)/$1\n    public static function crmOwnerColumn(): string\n    {\n        return \x27created_by\x27;\n    }\n/' app/Models/CrmTicket.php

echo "2/4 List endpoints: scope each query to what the user may reach"
sc() { # file  Model  var  permission
  perl -pi -e "s/(\\\$$3 = $2::query\\(\\))/\$1->accessibleBy(\\\$request->user(), '$4')/" "$1"
  grep -q "accessibleBy" "$1" || { echo "  did not patch $1"; exit 1; }
}
d=app/Http/Controllers/Crm
sc $d/LeadTableController.php         Lead         leads         crm_leads.view
sc $d/ContactTableController.php      Contact      contacts      crm_contacts.view
sc $d/OrganizationTableController.php Organization organizations crm_organizations.view
sc $d/CustomerTableController.php     Customer     customers     crm_customers.view
sc $d/OpportunityTableController.php  Opportunity  opportunities crm_opportunities.view
sc $d/TicketTableController.php       CrmTicket    tickets       crm_tickets.view
sc $d/ActivityTableController.php     Activity     activities    crm_activities.view

echo "3/4 Dropdown lookups: only offer records the user can reach"
t=$d/Concerns/LoadsCrmLookups.php
perl -pi -e '
  s/Organization::query\(\)->(orderBy|latest)/Organization::query()->accessibleBy(auth()->user(), "crm_organizations.view")->$1/g;
  s/Contact::query\(\)->(orderBy|latest)/Contact::query()->accessibleBy(auth()->user(), "crm_contacts.view")->$1/g;
  s/Customer::query\(\)->with/Customer::query()->accessibleBy(auth()->user(), "crm_customers.view")->with/g;
  s/Lead::query\(\)->latest/Lead::query()->accessibleBy(auth()->user(), "crm_leads.view")->latest/g;
  s/Opportunity::query\(\)->latest/Opportunity::query()->accessibleBy(auth()->user(), "crm_opportunities.view")->latest/g;
' $t

echo "4/4 Reports: own permission, and figures limited to reachable records"
r=$d/ReportController.php
perl -0pi -e '
  s/\$this->authorize\(\x27viewAny\x27, Lead::class\);/abort_unless(\$request->user()->can(\x27crm_reports.view\x27), 403);\n        \$user = \$request->user();/;
  s/Lead::query\(\)->toBase\(\)/Lead::query()->accessibleBy(\$user, \x27crm_leads.view\x27)->toBase()/g;
  s/Opportunity::query\(\)->toBase\(\)/Opportunity::query()->accessibleBy(\$user, \x27crm_opportunities.view\x27)->toBase()/g;
  s/Activity::query\(\)->toBase\(\)/Activity::query()->accessibleBy(\$user, \x27crm_activities.view\x27)->toBase()/g;
  s/CrmTicket::query\(\)->toBase\(\)/CrmTicket::query()->accessibleBy(\$user, \x27crm_tickets.view\x27)->toBase()/g;
  s/Customer::query\(\)->toBase\(\)/Customer::query()->accessibleBy(\$user, \x27crm_customers.view\x27)->toBase()/g;
' $r
grep -q "crm_reports.view" $r || { echo "  did not patch ReportController"; exit 1; }

echo
echo "Done. Next: add CrmServiceProvider to bootstrap/providers.php, run 'php artisan permissions:sync', review 'git diff'."
