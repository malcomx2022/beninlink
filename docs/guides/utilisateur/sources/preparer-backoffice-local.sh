#!/bin/bash
# Back-office local pour captures d'écran : SQLite, semences, jeu pilote, locataire pme.test.
W=/home/user/beninlink/web
S=${BACKOFFICE_LOCAL:-$(dirname "$0")/backoffice-local}; mkdir -p "$S"
rm -f "$S/recette.sqlite"; touch "$S/recette.sqlite"
export DB_CONNECTION=sqlite DB_DATABASE="$S/recette.sqlite" APP_INSTALLED=yes API_KEY=cle-locale-captures \
  SESSION_DRIVER=file CACHE_DRIVER=file QUEUE_CONNECTION=sync APP_URL=http://pme.test:8089 MAIL_MAILER=log \
  APP_DEBUG=true LOG_CHANNEL=single PUSH_DRIVER=null APP_ENV=local BROADCAST_DRIVER=log
cd "$W"
echo "== migrate"; php artisan migrate --force 2>&1 | tail -2
for c in PermissionSeeder GeneralSettingsSeeder PlanSeeder UploadSeeder HubSeeder DepartmentSeeder DesignationSeeder RoleSeeder UserSeeder DeliveryManSeeder HubInChargeSeeder DeliverycategorySeeder DeliveryChargeSeeder MerchantSeeder MerchantshopsSeeder ConfigSeeder PackagingSeeder CustomsRuleSeeder AccountHeadSeeder SmsSettingSeeder SmsSendSettingsSeeder NotificationSettingsSeeder SettingSeeder MerchantSettingSeeder CurrencySeeder SocialLinkSeeder ServiceSeeder WhyCourierSeeder FaqSeeder PartnerSeeder BlogSeeder PageSeeder SectionSeeder; do
  if php artisan db:seed --class="Database\\Seeders\\$c" --force > "$S/seed-$c.log" 2>&1; then echo "ok $c"; else echo "ÉCHEC $c ($(grep -m1 -oE 'SQLSTATE[^(]*|Error[^\n]{0,80}' "$S/seed-$c.log" | head -1))"; fi
done
echo "== pilote"; php artisan beninlink:pilote 2>&1 | tail -4
echo "== locataire"; php artisan tinker --execute='
$cid = (int) \App\Models\User::where("user_type", \App\Enums\UserType::ADMIN)->orderBy("id")->value("company_id");
echo "société pilote: $cid\n";
DB::table("tenants")->insert(["id" => "local", "company_id" => $cid, "created_at" => now(), "updated_at" => now()]);
foreach (["pme.test", "127.0.0.1"] as $d) { DB::table("domains")->insert(["domain" => $d, "tenant_id" => "local", "domain_name" => $d, "created_at" => now(), "updated_at" => now()]); }
DB::table("subscriptions")->insert(["company_id" => $cid, "user_id" => null, "plan_id" => DB::table("plans")->value("id"), "price" => 0, "parcel_count" => 100000, "deliveryman_count" => 1000, "days_count" => 365, "start_date" => now(), "expired_date" => now()->addDays(365), "created_at" => now(), "updated_at" => now()]);
echo "comptes: " . \App\Models\User::whereIn("user_type", [\App\Enums\UserType::ADMIN, \App\Enums\UserType::MERCHANT])->count() . "\n";
foreach (\App\Models\User::where("company_id", $cid)->orderBy("id")->limit(12)->get(["email","user_type","name"]) as $u) echo $u->user_type . " " . $u->email . " " . $u->name . "\n";
' 2>&1 | tail -16
echo "== serveur"; nohup php artisan serve --host=127.0.0.1 --port=8089 > "$S/serve.log" 2>&1 &
sleep 4; curl -s -o /dev/null -w "login: %{http_code}\n" -H "Host: pme.test" http://127.0.0.1:8089/login; curl -s -o /dev/null -w "racine: %{http_code}\n" -H "Host: pme.test" http://127.0.0.1:8089/
