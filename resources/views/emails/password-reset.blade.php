<!doctype html>
<html lang="ka">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>პაროლის აღდგენა — Vopi Platform</title>
</head>
<body style="margin:0;padding:0;background-color:#111322;font-family:'Noto Sans Georgian',Arial,Helvetica,sans-serif;color:#F8FAFC;">
    <div style="display:none;max-height:0;overflow:hidden;opacity:0;">
        პაროლის შესაცვლელად დააჭირე ღილაკს. ბმული {{ $minutes }} წუთის განმავლობაში მუშაობს.
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#111322;padding:40px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;">

                    <!-- Header (ზუსტად დაშბორდის მსგავსი) -->
                    <tr>
                        <td align="center" style="padding-bottom:24px;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="vertical-align:middle;padding-right:12px;">
                                        <img src="{{ url('https://vopi-36577.wasmer.app//images/logo.png') }}" width="44" height="44" alt="Vopi Platform" style="display:block;border:0;border-radius:12px;">
                                    </td>
                                    <td style="vertical-align:middle;text-align:left;">
                                        <div style="font-size:19px;font-weight:700;color:#FFFFFF;line-height:1.2;">Vopi Platform</div>
                                        <div style="font-size:12px;color:#8E94B2;margin-top:2px;">დროის მართვის პლატფორმა</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Main Card -->
                    <tr>
                        <td style="background-color:#1A1D30;border:1px solid #2B304D;border-radius:20px;overflow:hidden;">
                            <!-- Top Indigo Accent Line -->
                            <div style="height:4px;background-color:#5B4DF0;width:100%;"></div>

                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="padding:34px 30px 30px;">
                                        <!-- Status Pill -->
                                        <div style="display:inline-block;background-color:#232742;border:1px solid #383E63;color:#9FA8FF;font-size:12px;font-weight:700;padding:5px 12px;border-radius:999px;margin-bottom:18px;">
                                            უსაფრთხოება • პაროლის აღდგენა
                                        </div>

                                        <h1 style="margin:0 0 12px;font-size:22px;font-weight:700;line-height:1.3;color:#FFFFFF;">
                                            პაროლის აღდგენა
                                        </h1>

                                        <p style="margin:0 0 14px;font-size:15px;line-height:1.65;color:#E2E8F0;">
                                            გამარჯობა, <strong style="color:#FFFFFF;">{{ $name }}</strong>!
                                        </p>

                                        <p style="margin:0 0 28px;font-size:15px;line-height:1.65;color:#A3A9C7;">
                                            მივიღეთ მოთხოვნა შენი ანგარიშის პაროლის შესაცვლელად. ახალი პაროლის დასაყენებლად დააჭირე ქვემოთ მოცემულ ღილაკს.
                                        </p>

                                        <!-- Primary CTA Button (დაშბორდის ფერებში) -->
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 28px;">
                                            <tr>
                                                <td align="center">
                                                    <a href="{{ $link }}" style="display:inline-block;background-color:#5B4DF0;color:#FFFFFF;font-size:15px;font-weight:700;text-decoration:none;padding:14px 34px;border-radius:12px;">
                                                        პაროლის შეცვლა
                                                    </a>
                                                </td>
                                            </tr>
                                        </table>

                                        <!-- Inner Card (როგორც „დღეს“ / „ჩემი რეჟიმი“ ბლოკები) -->
                                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#22263E;border:1px solid #323859;border-radius:14px;margin-bottom:22px;">
                                            <tr>
                                                <td style="padding:14px 16px;">
                                                    <p style="margin:0 0 6px;font-size:13px;line-height:1.55;color:#CBD5E1;">
                                                        <strong style="color:#FFFFFF;">მოქმედების ვადა:</strong> ბმული მუშაობს <strong style="color:#9FA8FF;">{{ $minutes }} წუთის</strong> განმავლობაში და მხოლოდ ერთხელ.
                                                    </p>
                                                    <p style="margin:0;font-size:13px;line-height:1.55;color:#8E94B2;">
                                                        თუ შენ არ მოგითხოვია პაროლის აღდგენა, უბრალოდ უგულებელყავი ეს წერილი — პაროლი არ შეიცვლება.
                                                    </p>
                                                </td>
                                            </tr>
                                        </table>

                                        <!-- Divider -->
                                        <div style="height:1px;background-color:#2B304D;margin:0 0 18px;"></div>

                                        <!-- Fallback Link -->
                                        <p style="margin:0 0 6px;font-size:12px;line-height:1.5;color:#7C83A3;">
                                            თუ ღილაკი არ მუშაობს, დააკოპირე ეს მისამართი ბრაუზერში:
                                        </p>
                                        <p style="margin:0;font-size:12px;line-height:1.5;word-break:break-all;">
                                            <a href="{{ $link }}" style="color:#8B80FF;text-decoration:underline;">{{ $link }}</a>
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td align="center" style="padding:22px 12px 0;">
                            <p style="margin:0 0 4px;font-size:12px;font-weight:600;color:#8E94B2;">
                                Vopi Platform
                            </p>
                            <p style="margin:0;font-size:11px;color:#5E6482;">
                                ეს ავტომატური შეტყობინებაა, გთხოვთ არ უპასუხოთ.
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
