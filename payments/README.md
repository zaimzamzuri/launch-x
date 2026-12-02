# Payment methods

Each file here named `{Name}Gateway.php` adds a payment method: one class, `{Name}Gateway`, that extends
`PaymentGateway` (`services/PaymentGateway.php`). LaunchX finds it on its own. It then appears under
Admin › Settings › Payment Gateways, with its settings and an on/off switch.

To write one, use the blueprint: Admin › Settings › Payment Gateways › **Add a payment method** gives
it ready to paste into an AI assistant ([template](../docs/PAYMENT_GATEWAY_BLUEPRINT.md)).
`examples/ExampleGateway.php` is a complete example. Files in `examples/` are never loaded.

A file that can't load is switched off on its own. The reason shows in Settings and in Admin › Errors.
