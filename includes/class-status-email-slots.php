<?php // phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, WordPress.Files.FileName.InvalidClassFileName -- intentional: one tiny class per email slot.
/**
 * Distinct class names for status emails.
 *
 * WooCommerce's email preview and "Send a test email" find an email by its PHP
 * class name, so every status email needs its own class. Each slot is an empty
 * subclass; Emails::register_emails() hands them out in a stable order. More
 * emails than slots still send correctly, only their preview falls back.
 *
 * @package StatusDesk
 */

namespace StatusDesk;

defined( 'ABSPATH' ) || exit;

/** Status email slot 1. */
class Status_Email_Slot_1 extends Status_Email {}
/** Status email slot 2. */
class Status_Email_Slot_2 extends Status_Email {}
/** Status email slot 3. */
class Status_Email_Slot_3 extends Status_Email {}
/** Status email slot 4. */
class Status_Email_Slot_4 extends Status_Email {}
/** Status email slot 5. */
class Status_Email_Slot_5 extends Status_Email {}
/** Status email slot 6. */
class Status_Email_Slot_6 extends Status_Email {}
/** Status email slot 7. */
class Status_Email_Slot_7 extends Status_Email {}
/** Status email slot 8. */
class Status_Email_Slot_8 extends Status_Email {}
/** Status email slot 9. */
class Status_Email_Slot_9 extends Status_Email {}
/** Status email slot 10. */
class Status_Email_Slot_10 extends Status_Email {}
/** Status email slot 11. */
class Status_Email_Slot_11 extends Status_Email {}
/** Status email slot 12. */
class Status_Email_Slot_12 extends Status_Email {}
/** Status email slot 13. */
class Status_Email_Slot_13 extends Status_Email {}
/** Status email slot 14. */
class Status_Email_Slot_14 extends Status_Email {}
/** Status email slot 15. */
class Status_Email_Slot_15 extends Status_Email {}
/** Status email slot 16. */
class Status_Email_Slot_16 extends Status_Email {}
/** Status email slot 17. */
class Status_Email_Slot_17 extends Status_Email {}
/** Status email slot 18. */
class Status_Email_Slot_18 extends Status_Email {}
/** Status email slot 19. */
class Status_Email_Slot_19 extends Status_Email {}
/** Status email slot 20. */
class Status_Email_Slot_20 extends Status_Email {}
/** Status email slot 21. */
class Status_Email_Slot_21 extends Status_Email {}
/** Status email slot 22. */
class Status_Email_Slot_22 extends Status_Email {}
/** Status email slot 23. */
class Status_Email_Slot_23 extends Status_Email {}
/** Status email slot 24. */
class Status_Email_Slot_24 extends Status_Email {}
/** Status email slot 25. */
class Status_Email_Slot_25 extends Status_Email {}
/** Status email slot 26. */
class Status_Email_Slot_26 extends Status_Email {}
/** Status email slot 27. */
class Status_Email_Slot_27 extends Status_Email {}
/** Status email slot 28. */
class Status_Email_Slot_28 extends Status_Email {}
/** Status email slot 29. */
class Status_Email_Slot_29 extends Status_Email {}
/** Status email slot 30. */
class Status_Email_Slot_30 extends Status_Email {}
/** Status email slot 31. */
class Status_Email_Slot_31 extends Status_Email {}
/** Status email slot 32. */
class Status_Email_Slot_32 extends Status_Email {}
/** Status email slot 33. */
class Status_Email_Slot_33 extends Status_Email {}
/** Status email slot 34. */
class Status_Email_Slot_34 extends Status_Email {}
/** Status email slot 35. */
class Status_Email_Slot_35 extends Status_Email {}
/** Status email slot 36. */
class Status_Email_Slot_36 extends Status_Email {}
/** Status email slot 37. */
class Status_Email_Slot_37 extends Status_Email {}
/** Status email slot 38. */
class Status_Email_Slot_38 extends Status_Email {}
/** Status email slot 39. */
class Status_Email_Slot_39 extends Status_Email {}
/** Status email slot 40. */
class Status_Email_Slot_40 extends Status_Email {}
