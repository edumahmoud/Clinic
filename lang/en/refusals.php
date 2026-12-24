<?php

declare(strict_types=1);

/*
| What a refusal says to the person who has to act on it.
|
| The key is the reason code the API also returns; the sentence is what a screen shows
| as it is. A code with no sentence here reaches a manager as one generic line, which
| is how every failure came to look the same.
*/

return [
    'booking_capability_required' => 'You need the booking grant for this branch. Ask the centre manager to give it to you.',
    'staff_capability_required' => 'This needs the staff-management grant. Ask the centre manager to do it.',
    'claim_required' => 'Take the call first, then record what the patient said.',
    'claim_taken' => 'Another employee took this call before you. Refresh the screen to see its state.',
    'confirmation_already_decided' => 'The patient\'s answer is already recorded on this visit; it is not recorded twice.',
    'not_claimed' => 'Nobody holds this visit right now.',
    'not_your_visit' => 'This visit is not yours.',
    'not_yours' => 'This is not yours.',
    'branch_not_found' => 'That branch does not exist. Refresh and pick another.',
    'branch_scope_required' => 'Pick the branch you are working in first.',
    'doctor_scope_forbidden' => 'You cannot read another doctor\'s visits.',
    'doctor_profile_required' => 'This account has no doctor profile.',
    'doctor_profile_not_found' => 'The doctor profile does not exist.',
    'patient_profile_not_found' => 'The patient profile does not exist.',
    'not_the_appointment_doctor' => 'This action belongs to the visit\'s own doctor.',
    'unsupported_format' => 'That file type is not supported. Use an image or a PDF.',
    'apology_window_invalid' => 'That apology window is not valid. Check the hours and try again.',
    'audience_changed' => 'The number of recipients changed since you looked. Check it and send again.',
    'photo_link_invalid' => 'That photo link is not valid. Upload the picture again.',
    'phone_taken' => 'That number already belongs to another account. Check it, or use a different number.',
    'email_taken' => 'That email already belongs to another account. Use a different one.',
    'last_supervisor' => 'A centre cannot be left without a manager. Make somebody else a manager first.',
    'self_change' => 'You cannot change your own role or grants. Ask another manager.',
    'supervisor_required' => 'This change needs the centre\'s manager.',
    'supervisor_holds_every_capability' => 'The manager\'s role holds every capability, so it is not edited one by one.',
    'post_not_found' => 'That job is not one of the centre\'s jobs.',
    'user_not_found' => 'That account does not exist.',
    'role_not_found' => 'That role is not one of the centre\'s roles.',
    'already_member' => 'That account is already a member of this centre.',
    'member_not_found' => 'That member is not in this centre.',
    'appointment_not_found' => 'That visit does not exist.',
    'visit_not_live' => 'This visit can no longer take that action.',
    'no_show_too_early' => 'It is too early to record a no-show.',
    'transition_not_allowed' => 'That action is not allowed in the visit\'s current state.',
    'payment_not_collected' => 'Record the payment first, then start the visit.',
    'nothing_to_collect' => 'Nothing is owed on this visit.',
    'finance_forbidden' => 'You cannot collect this visit\'s money.',
    'slot_in_the_past' => 'That time has passed. Pick a time ahead.',
    'slot_not_open' => 'That time is no longer open.',
    'slot_already_reserved' => 'That time is taken by somebody else.',
    'already_booked_that_day' => 'You already have a visit that day. Cancel it first, then book again.',
    'reschedule_across_doctors' => 'Moving to another doctor is a new booking, not a move.',
    'reschedule_across_booking_modes' => 'A visit cannot move between two different booking modes.',
    'reschedule_same_slot' => 'The new time is the same time.',
    'obligation_settled' => 'This visit\'s money has been collected, so its service cannot change. Start with a refund.',
    'daily_limit_reached' => 'The doctor has reached their limit for that day.',
    'doctor_busy' => 'The doctor is busy at that time.',
    'hours_unavailable' => 'Opening hours cannot be saved right now. Tell support.',
    'capability_not_held' => 'You cannot grant a capability you do not hold yourself. Ask a manager who holds it.',
    'membership_exists' => 'That account is already a member of this centre.',
    'membership_not_found' => 'That membership is not in this centre.',
    'license_not_doctor' => 'A licence number belongs to a doctor, and the role you picked is not one.',
    'license_taken' => 'That licence number is already on another doctor.',
    'prescription_exists' => 'This visit already has a prescription. Correct it instead of writing a second one.',
    'prescription_not_found' => 'This visit has no prescription yet.',
    'attachment_too_large' => 'The file is larger than 4 MB. Reduce it and upload it again.',
    'unsupported_attachment_type' => 'An attachment must be an image or a PDF. Change the format and upload it again.',
    'not_the_record_author' => 'Files are added to a note you wrote, or to a note on your own visit.',
    'not_allowed_to_read_record' => 'You cannot read this file: you have no treating relationship with this patient.',
    'medical_record_needs_content' => 'A record needs a diagnosis, notes, or both.',
];
