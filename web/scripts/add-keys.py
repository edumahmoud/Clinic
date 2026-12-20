import io

AR = {
    "desk.collect": "تحصيل",
    "desk.collectFor": "تحصيل من المريض",
    "desk.amount": "المبلغ",
    "desk.method": "طريقة الدفع",
    "desk.methods.cash": "نقدي",
    "desk.methods.card": "بطاقة",
    "desk.methods.transfer": "تحويل",
    "desk.collected": "تم تسجيل التحصيل.",
    "desk.collectFailed": "تعذّر تسجيل التحصيل.",
    "desk.noObligation": "لا توجد مستحقات على هذه الزيارة.",
    "desk.remaining": "المتبقي",
    "desk.noFinance": "ليس لديك صلاحية التحصيل في هذا الفرع.",
}

EN = {
    "desk.collect": "Collect",
    "desk.collectFor": "Collect from the patient",
    "desk.amount": "Amount",
    "desk.method": "Method",
    "desk.methods.cash": "Cash",
    "desk.methods.card": "Card",
    "desk.methods.transfer": "Transfer",
    "desk.collected": "The payment is recorded.",
    "desk.collectFailed": "The payment was not recorded.",
    "desk.noObligation": "Nothing is owed on this visit.",
    "desk.remaining": "Remaining",
    "desk.noFinance": "You do not have the collection grant in this branch.",
}


def insert(source: str, marker: str, data: dict, closer: str) -> str:
    start = source.index(marker)
    end = source.index(closer, start)
    block = "".join(f'  "{key}": "{value}",\n' for key, value in data.items())
    return source[: end + 1] + block + source[end + 1 :]


path = "lib/i18n.ts"
text = io.open(path, encoding="utf-8").read()
text = insert(text, "const ar = {", AR, "\n} as const;")
text = insert(text, "const en: Record<MessageKey, string> = {", EN, "\n};")
io.open(path, "w", encoding="utf-8").write(text)
print("keys ok")
