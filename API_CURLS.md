# TransportSDR API cURL examples

Use `http://localhost/TransportSDR/public/api` as the base URL when the project is served by XAMPP. Replace `YOUR_BEARER_TOKEN`, IDs, and sample values as needed.

## 1. Sign up (optional referral code)

```bash
curl --request POST 'http://localhost/TransportSDR/public/api/auth/signup' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "agency_name": "Demo Travels",
    "owner_name": "Rahul Sharma",
    "mobile_number": "9876543210",
    "email": "rahul@example.com",
    "password": "Password@123",
    "password_confirmation": "Password@123",
    "referral_code": "TRANS12345"
  }'
```

`referral_code` is optional. A unique 9-character code (`TRANS` + 5 digits) is generated for the new user and emailed to them.

## 2. OTP registration (optional referral code)

```bash
curl --request POST 'http://localhost/TransportSDR/public/api/auth/register/send-otp' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "vendor_name": "Demo Travels",
    "owner_name": "Rahul Sharma",
    "phone": "9876543210",
    "email": "rahul.otp@example.com",
    "referral_code": "TRANS12345"
  }'
```

## 3. Find a user by referral code

```bash
curl --request GET 'http://localhost/TransportSDR/public/api/referrals/users/TRANS12345' \
  --header 'Accept: application/json'
```

## Login OTP with referral code

When a valid code is supplied, the referred user's `referred_by` column is set to the owner of that code. The user's own unique `referral_code` is not overwritten.

```bash
curl --request POST 'http://localhost/TransportSDR/public/api/auth/send-otp' \
  --header 'Accept: application/json' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "email": "referred-user@example.com",
    "referral_code": "TRANS12345"
  }'
```

## 4. Get logged-in profile (includes referral code and wallet balance)

```bash
curl --request GET 'http://localhost/TransportSDR/public/api/v1/auth/me' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

## 5. Create lead with trip type and GST

`total_amount` in the request is the pre-GST/base amount. In the response, `base_amount` is the original amount and `total_amount`/`total_with_tax` contain the GST-inclusive amount.

```bash
curl --request POST 'http://localhost/TransportSDR/public/api/v1/leads' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "trip_route": "Fursungi - Hadapsar - Katraj",
    "trip_type": "local_trip",
    "trip_date": "2026-12-15",
    "duration_days": 1,
    "vehicle_type": 1,
    "seating_capacity": 20,
    "pickup_address": "Fursungi, Maharashtra, India",
    "points": [
      {"type":"pickup","name":"Fursungi","lat":18.4727,"lng":73.9580,"order":1},
      {"type":"stop","name":"Hadapsar","lat":18.5089,"lng":73.9259,"order":2},
      {"type":"end","name":"Katraj","lat":18.4575,"lng":73.8677,"order":3}
    ],
    "customer_name": "Rahul Sharma",
    "customer_contact": "9888888888",
    "total_amount": 25000,
    "advance_amount": 5000,
    "gst": true,
    "gst_percentage": 18
  }'
```

Supported `trip_type` examples: `local_trip`, `outstation_trip`, `one_way_trip`, `round_trip`, `airport_transfer`, `railway_station_transfer`, `sightseeing_trip`, `multi_city_trip`, `corporate_trip`, `tour_package`, `weekend_trip`, and `custom_trip`.

For backward compatibility, the API also accepts `is_gst`, `gst_percent`, and the requested misspelling `gst_persentage`.

## 6. Update lead trip type/GST

```bash
curl --request PUT 'http://localhost/TransportSDR/public/api/v1/leads/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "trip_type": "round_trip",
    "total_amount": 30000,
    "advance_amount": 10000,
    "gst": true,
    "gst_percentage": 18
  }'
```

## 7. Get leads / get one lead

```bash
curl --request GET 'http://localhost/TransportSDR/public/api/v1/leads?status=pending&per_page=20' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

```bash
curl --request GET 'http://localhost/TransportSDR/public/api/v1/leads/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

## 8. Multi-stop distance and toll estimate (free APIs)

Points are visited in the array order. The endpoint supports 2–25 points.

```bash
curl --request POST 'http://localhost/TransportSDR/public/api/v1/route-estimates' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "points": [
      {"name":"Fursungi","lat":18.4727,"lng":73.9580},
      {"name":"Hadapsar","lat":18.5089,"lng":73.9259},
      {"name":"Katraj","lat":18.4575,"lng":73.8677}
    ]
  }'
```

The route distance/time comes from the free OSRM/OpenStreetMap service. Toll plazas and any available `charge` values come from free OpenStreetMap/Overpass data. When a toll price is not published in OpenStreetMap, that plaza has `price: null`, `pricing_complete` is `false`, and `total_toll_price` is `null`; `known_toll_price_total` still totals all known prices. If Overpass is temporarily unavailable, `toll_data_available` is `false`. This prevents the API from presenting missing data as an exact zero.

## 9. Get corporate by ID

```bash
curl --request GET 'http://localhost/TransportSDR/public/api/v1/corporates/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

The singular alias `/api/v1/corporate/1` is also supported.

## 10. Update corporate

```bash
curl --request PUT 'http://localhost/TransportSDR/public/api/v1/corporates/1' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "company_name": "ABC Corporate Mobility",
    "contact_person": "Amit Patil",
    "phone": "9681170546",
    "email": "travel@abc.example",
    "address": "Pune, Maharashtra",
    "gstin": "27ABCDE1234F1Z5",
    "pan": "ABCDE1234F",
    "contract_type": "monthly",
    "monthly_package": 5888,
    "per_day_rate": 0,
    "per_km_rate": 18,
    "extra_hour_rate": 250,
    "holiday_rate": 1000,
    "extra_duty_rate": 1500,
    "included_km": 2500,
    "included_hours": 240,
    "vehicle_type": "Bus (20)",
    "number_of_vehicles": 7,
    "duty_type": "general",
    "is_gst": true,
    "gst_percent": 18,
    "contract_start": "2026-12-01",
    "contract_end": "2027-11-30",
    "is_active": true,
    "notes": "Annual corporate transport contract"
  }'
```

`PATCH` can be used instead of `PUT` when sending only changed fields.

## 11. Verify subscription payment and credit referral reward

Referral credit is automatic after successful Razorpay verification: payment 1 = 50%, payment 2 = 25%, payment 3 = 25%, and later payments = no reward. Each subscription can be rewarded only once.

```bash
curl --request POST 'http://localhost/TransportSDR/public/api/v1/subscriptions/verify-payment' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN' \
  --header 'Content-Type: application/json' \
  --data-raw '{
    "subscription_id": 12,
    "razorpay_payment_id": "pay_xxxxxxxxxxxxxx",
    "razorpay_signature": "RAZORPAY_SIGNATURE"
  }'
```

## 12. Referral wallet balance and bonus history

```bash
curl --request GET 'http://localhost/TransportSDR/public/api/v1/wallet/referrals?per_page=20' \
  --header 'Accept: application/json' \
  --header 'Authorization: Bearer YOUR_BEARER_TOKEN'
```

Every credited bonus is also recorded as a cashbook income entry with category `referral_bonus` and payment mode `wallet`.
