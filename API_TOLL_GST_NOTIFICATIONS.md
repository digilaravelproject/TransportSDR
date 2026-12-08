# Toll, GST quotation and notification APIs

Set these Postman variables: `base_url` (for example `http://localhost/TransportSDR/public`) and `token` (Sanctum bearer token). Run `php artisan migrate` after deploying these changes.

## 1. Route distance, toll plazas and estimated toll price

For official estimated toll pricing, configure `GOOGLE_ROUTES_API_KEY`. Without it, the API still returns toll plaza metadata from the free OpenStreetMap fallback, but a plaza whose source has no published charge has `price: null`.

```bash
curl --location '{{base_url}}/api/v1/route-estimates' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer {{token}}' \
--data '{
  "points": [
    {"name":"Lucknow","lat":26.8467,"lng":80.9462},
    {"name":"Agra","lat":27.1767,"lng":78.0081},
    {"name":"Delhi","lat":28.6139,"lng":77.2090}
  ]
}'
```

Use `data.total_toll_price` as the lead's `toll_amount` when `data.pricing_complete` is `true`. Store `data.tolls` as `tolls` and `data.distance_km` as `route_distance_km`.

## 2. Create lead with toll and final GST quotation

Formula: `taxable_subtotal = transport_amount + toll_amount`; `tax_amount = taxable_subtotal × gst_percent / 100`; `final_quotation_amount = taxable_subtotal + tax_amount`; `pending_amount = final_quotation_amount - advance_amount`.

```bash
curl --location '{{base_url}}/api/v1/leads' \
--header 'Accept: application/json' \
--header 'Content-Type: application/json' \
--header 'Authorization: Bearer {{token}}' \
--data '{
  "trip_route":"Lucknow to Delhi",
  "trip_type":"one_way",
  "trip_date":"2026-12-20",
  "duration_days":2,
  "vehicle_type":1,
  "seating_capacity":32,
  "pickup_address":"Hazratganj, Lucknow",
  "points":[
    {"type":"start","name":"Lucknow","lat":26.8467,"lng":80.9462,"order":0},
    {"type":"stop","name":"Agra","lat":27.1767,"lng":78.0081,"order":1},
    {"type":"end","name":"Delhi","lat":28.6139,"lng":77.2090,"order":2}
  ],
  "customer_name":"Rahul Sharma",
  "customer_contact":"9888888888",
  "transport_amount":25000,
  "toll_amount":840,
  "route_distance_km":554.30,
  "tolls":[
    {"osm_id":123,"name":"Example Toll Plaza","latitude":27.10,"longitude":79.20,"price":840,"currency":"INR"}
  ],
  "gst":true,
  "gst_percentage":18,
  "advance_amount":20000
}'
```

For this example the response contains `transport_amount: 25000`, `toll_amount: 840`, `taxable_subtotal: 25840`, `tax_amount: 4651.20`, `final_quotation_amount: 30491.20`, and `pending_amount: 10491.20`.

## 3. Lead read/update APIs (all include toll and GST fields)

```bash
curl --location '{{base_url}}/api/v1/leads?status=quoted&search=Lucknow&from=2026-12-01&to=2026-12-31&per_page=20' --header 'Accept: application/json' --header 'Authorization: Bearer {{token}}'
```

```bash
curl --location '{{base_url}}/api/v1/leads/1' --header 'Accept: application/json' --header 'Authorization: Bearer {{token}}'
```

```bash
curl --request PUT --location '{{base_url}}/api/v1/leads/1' \
--header 'Accept: application/json' --header 'Content-Type: application/json' --header 'Authorization: Bearer {{token}}' \
--data '{"transport_amount":26000,"toll_amount":900,"gst":true,"gst_percentage":18,"advance_amount":20000}'
```

```bash
curl --location '{{base_url}}/api/v1/leads/stats' --header 'Accept: application/json' --header 'Authorization: Bearer {{token}}'
```

```bash
curl --location '{{base_url}}/api/v1/leads/1/quotation' --header 'Accept: application/json' --header 'Authorization: Bearer {{token}}'
```

```bash
curl --request PATCH --location '{{base_url}}/api/v1/leads/1/status' --header 'Accept: application/json' --header 'Content-Type: application/json' --header 'Authorization: Bearer {{token}}' --data '{"status":"quoted"}'
```

## 4. Register/unregister a mobile FCM token

```bash
curl --location '{{base_url}}/api/v1/mobile-tokens' \
--header 'Accept: application/json' --header 'Content-Type: application/json' --header 'Authorization: Bearer {{token}}' \
--data '{"token":"FCM_DEVICE_REGISTRATION_TOKEN","platform":"android","device_id":"phone-uuid-123"}'
```

```bash
curl --request DELETE --location '{{base_url}}/api/v1/mobile-tokens' \
--header 'Accept: application/json' --header 'Content-Type: application/json' --header 'Authorization: Bearer {{token}}' \
--data '{"token":"FCM_DEVICE_REGISTRATION_TOKEN"}'
```

## 5. Stored notifications

```bash
curl --location '{{base_url}}/api/v1/notifications?unread_only=1&per_page=20' --header 'Accept: application/json' --header 'Authorization: Bearer {{token}}'
```

```bash
curl --request PATCH --location '{{base_url}}/api/v1/notifications/1/read' --header 'Accept: application/json' --header 'Authorization: Bearer {{token}}'
```

## Push notification payload (FCM HTTP v1)

```json
{
  "message": {
    "token": "FCM_DEVICE_REGISTRATION_TOKEN",
    "notification": {
      "title": "Vehicle certificate expires in 7 days",
      "body": "INSURANCE for vehicle UP32AB1234 expires on 15 Dec 2026."
    },
    "data": {
      "notification_id": "101",
      "type": "vehicle_certificate_expiry",
      "action": "vehicle_certificate_expiry",
      "vehicle_id": "12",
      "vehicle_document_id": "45",
      "document_type": "insurance",
      "expiry_date": "2026-12-15",
      "days_remaining": "7",
      "reminder_stage": "7_days"
    },
    "android": {"priority":"high","notification":{"sound":"default"}},
    "apns": {"payload":{"aps":{"sound":"default","content-available":1}}}
  }
}
```

All FCM `data` values are strings, which is required for cross-platform FCM delivery.

## When stored + push + email are sent

- Lead created, updated, deleted, status changed, converted to trip, note added, vehicle assigned, driver assigned, expense added, and duty sheet uploaded.
- Trip created, deleted, started, completed, payment received, vehicle/driver assigned or removed, expense added, and duty sheet uploaded.
- Finance income/expense entry notifications already emitted by the finance module.
- Lead follow-up scheduling failure.
- Vehicle certificate expiry: exactly 1 calendar month, 7 days, 3 days, 2 days, and 1 day before expiry. The daily scheduler runs at 09:00 application time and uses an event key to prevent duplicate alerts.

To test the certificate job for a chosen date:

```bash
php artisan notifications:vehicle-certificate-expiry --date=2026-12-08
```

Each event creates one in-app notification per appropriate recipient, then attempts push delivery to every active token and email delivery to the user's email. Results are recorded in the notification's `delivery` field.
