# Custom webhook

Add an integration of type **Custom webhook** with an optional signing secret and headers, then a pixel whose ID is the endpoint URL (public https address).

```json
{ "type": "trackflow.event", "test": false,
  "event": { "id": "01J…", "event_id": "ORDER-1001", "event_name": "Purchase", "event_time": 1798000000,
             "event_source_url": "…", "action_source": "website", "source": "browser",
             "user_data": { "em": "<sha256>" }, "custom_data": { "value": 1499, "currency": "BDT" },
             "context": {}, "consent": null } }
```

Answer with any 2xx within 15 seconds. 408, 425, 429 and 5xx are retried; anything else is final. A retry can arrive twice, so ignore an `event.id` you have already handled.

Verify the signature over the raw body:

```php
$expected = 'sha256='.hash_hmac('sha256', $_SERVER['HTTP_X_TRACKFLOW_TIMESTAMP'].'.'.$rawBody, $secret);
$ok = hash_equals($expected, $_SERVER['HTTP_X_TRACKFLOW_SIGNATURE'])
    && abs(time() - (int) $_SERVER['HTTP_X_TRACKFLOW_TIMESTAMP']) < 300;
```
