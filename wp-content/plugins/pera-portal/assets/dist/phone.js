// Standalone Portal phone field. The base dialing data matches the Pera CRM country list,
// with additional country/territory entries; no CRM assets or service are needed.
(() => {
    'use strict';
    if (window.PeraPortalPhone) return;
    const entries = 'AF+93 AL+355 DZ+213 AD+376 AO+244 AR+54 AM+374 AU+61 AT+43 AZ+994 BH+973 BD+880 BY+375 BE+32 BZ+501 BJ+229 BO+591 BA+387 BW+267 BR+55 BN+673 BG+359 BF+226 BI+257 KH+855 CM+237 CA+1 CV+238 CF+236 TD+235 CL+56 CN+86 CO+57 KM+269 CG+242 CR+506 CI+225 HR+385 CU+53 CY+357 CZ+420 DK+45 DJ+253 DO+1 EC+593 EG+20 SV+503 GQ+240 ER+291 EE+372 ET+251 FI+358 FR+33 GA+241 GM+220 GE+995 DE+49 GH+233 GR+30 GT+502 GN+224 GW+245 GY+592 HT+509 HN+504 HK+852 HU+36 IS+354 IN+91 ID+62 IR+98 IQ+964 IE+353 IL+972 IT+39 JM+1 JP+81 JO+962 KZ+7 KE+254 KW+965 KG+996 LA+856 LV+371 LB+961 LS+266 LR+231 LY+218 LI+423 LT+370 LU+352 MO+853 MK+389 MG+261 MW+265 MY+60 MV+960 ML+223 MT+356 MR+222 MU+230 MX+52 MD+373 MC+377 MN+976 ME+382 MA+212 MZ+258 MM+95 NA+264 NP+977 NL+31 NZ+64 NI+505 NE+227 NG+234 NO+47 OM+968 PK+92 PA+507 PY+595 PE+51 PH+63 PL+48 PT+351 QA+974 RO+40 RU+7 RW+250 SA+966 SN+221 RS+381 SL+232 SG+65 SK+421 SI+386 SO+252 ZA+27 KR+82 ES+34 LK+94 SD+249 SR+597 SE+46 CH+41 SY+963 TW+886 TJ+992 TZ+255 TH+66 TG+228 TN+216 TR+90 TM+993 UG+256 UA+380 AE+971 GB+44 US+1 UY+598 UZ+998 VE+58 VN+84 YE+967 ZM+260 ZW+263 AG+1 AI+1 AS+1 AW+297 AX+358 BB+1 BM+1 BQ+599 BS+1 BT+975 CC+61 CD+243 CK+682 CW+599 CX+61 DM+1 EH+212 FK+500 FO+298 FJ+679 FM+691 GD+1 GF+594 GG+44 GI+350 GL+299 GP+590 GU+1 IM+44 IO+246 JE+44 KI+686 KN+1 KP+850 LC+1 MF+590 MH+692 MP+1 MQ+596 MS+1 NC+687 NF+672 NR+674 NU+683 PF+689 PG+675 PM+508 PR+1 PS+970 PW+680 RE+262 SB+677 SC+248 SH+290 SJ+47 SM+378 SS+211 ST+239 SX+1 TC+1 TK+690 TL+670 TO+676 TT+1 TV+688 VA+39 VC+1 VG+1 VI+1 VU+678 WF+681 WS+685 XK+383 YT+262'.split(' ').map(v=>[v.slice(0,2),v.slice(2)]);
    const names = typeof Intl.DisplayNames === 'function' ? new Intl.DisplayNames(['en'],{type:'region'}) : null;
    const countries = entries.map(([iso,code])=>({iso,code,name:names?.of(iso)||iso})).sort((a,b)=>a.name.localeCompare(b.name));
    const codes = [...new Set(countries.map(c=>c.code))].sort((a,b)=>b.length-a.length);
    function dialingLabel(code) {
        const isos=entries.filter(([,dial])=>dial===code).map(([iso])=>iso);
        // Keep the most familiar NANP abbreviations first; the remaining territories
        // are still listed, and the country selector never guesses a country from +1.
        if (code==='+1') {
            return code+' '+['US','CA',...isos.filter(iso=>iso!=='US' && iso!=='CA')].join('/');
        }
        return code+' '+isos.join('/');
    }
    const data = new WeakMap();
    const compact = value => String(value??'').trim().replace(/[\s().-]/g,'').replace(/^00/,'+');
    function attach(input) {
        if (!input || data.has(input)) return data.get(input);
        const label=input.closest('label');
        const title=label?.firstChild?.textContent?.trim() || 'Phone number';
        input.setAttribute('aria-label',title);
        input.type='tel';
        input.autocomplete='tel-national';
        input.inputMode='tel';
        const wrap=document.createElement('span');
        wrap.className='pp-phone';
        const country=document.createElement('select');
        country.className='pp-phone-code pera-input';
        country.setAttribute('aria-label','Country code');
        country.add(new Option('Code / +number',''));
        for (const c of countries) {
            country.add(new Option(c.code+' '+c.iso+(c.name===c.iso?'':' — '+c.name),c.iso));
        }
        input.before(wrap);
        wrap.append(country,input);
        let legacy='';
        let ambiguousOption=null;
        // Only show a combined dialing-prefix option when an existing or pasted
        // international number is ambiguous. The normal list contains countries only.
        function selectCountry(selection) {
            const ambiguous=selection.startsWith('+');
            if (ambiguousOption && ambiguousOption.value!==selection) {
                ambiguousOption.remove();
                ambiguousOption=null;
            }
            if (ambiguous && !ambiguousOption) {
                ambiguousOption=new Option(dialingLabel(selection),selection);
                country.add(ambiguousOption,1);
            }
            country.value=selection;
        }
        function selectedCode() {
            return country.value.startsWith('+') ? country.value : countries.find(c=>c.iso===country.value)?.code || '';
        }
        function value() {
            const raw=compact(input.value);
            if (!raw) return '';
            if (/^\+[1-9][0-9]{5,17}$/.test(raw)) return raw;
            if (/^[0-9]+$/.test(raw)) {
                const code=selectedCode();
                if (code && /^\+[1-9][0-9]{5,17}$/.test(code+raw)) return code+raw;
                if (!code && legacy && raw===legacy) return raw;
            }
            return null;
        }
        function validate() {
            input.setCustomValidity(value()===null && !input.readOnly ? 'Select a country code and enter the number, or paste a complete international +number.' : '');
        }
        function set(value, preserveCountry=false) {
            const raw=compact(value);
            const code=codes.find(c=>raw.startsWith(c)&&raw.length>c.length);
            const matches=countries.filter(c=>c.code===code);
            const retained=preserveCountry && matches.some(c=>c.iso===country.value) ? country.value : '';
            selectCountry(code ? (retained || (matches.length===1?matches[0].iso:code)) : '');
            input.value=code ? raw.slice(code.length) : String(value??'');
            legacy=!code && /^[0-9]+$/.test(raw) ? raw : '';
            validate();
        }
        function lock(locked) {
            input.readOnly=locked;
            country.disabled=locked;
            validate();
        }
        country.addEventListener('change',()=>{
            selectCountry(country.value);
            input.dispatchEvent(new Event('input',{bubbles:true}));
        });
        input.addEventListener('input',validate);
        input.addEventListener('blur',()=>{
            if (compact(input.value).startsWith('+') && value()!==null) set(input.value,true);
        });
        input.form?.addEventListener('formdata',event=>{
            if (input.name && event.formData.has(input.name)) {
                const full=value();
                if (full!==null) event.formData.set(input.name,full);
            }
        });
        function snapshot() {return {raw:input.value,country:country.value,legacy};}
        function restore(draft) {
            input.value=draft.raw;
            selectCountry(draft.country);
            legacy=draft.legacy;
            validate();
        }
        const field={value,set,lock,country,input,snapshot,restore};
        data.set(input,field);
        set(input.value);
        return field;
    }
    window.PeraPortalPhone={attach,value:input=>data.get(input)?.value() ?? (data.has(input)?null:input?.value||'')};
})();
