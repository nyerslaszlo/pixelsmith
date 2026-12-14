# Pixelsmith

Pixelsmith lets users spend US-dollar credits on generated images while operators reconcile user charges against Pixelforge's provider costs.

## Language

**Credit**:
A US-dollar-denominated unit used to pay for generations. Credits represent simulated purchases only, not real payments or withdrawable money.
_Avoid_: Token, point, real-money balance

**Credit Balance**:
The net credits available to a user after completed generation charges and credits held for active generations.
_Avoid_: Account balance, wallet balance

**Credit Purchase**:
A simulated addition of credits to a user's Credit Balance. No payment instrument or real financial transaction is involved.
_Avoid_: Order, payment, deposit

**Credit Reservation**:
The portion of a user's Credit Balance held for an active generation's possible charge.
_Avoid_: Authorization hold, pending payment

**Credit Spend**:
The actual amount charged to users for successful generations. Estimates and Credit Reservations are not Credit Spend.
_Avoid_: Revenue, purchase total

**Provider Cost**:
The amount Pixelforge charges Pixelsmith for successful generation usage.
_Avoid_: Credit Spend, user charge

**Profit**:
Credit Spend minus Provider Cost for the same generations and reporting period.
_Avoid_: Margin, net revenue

**Usage Report**:
Pixelforge's authoritative daily billing report for one API key, grouped by UTC generation-completion day.
_Avoid_: Generation History, invoice
