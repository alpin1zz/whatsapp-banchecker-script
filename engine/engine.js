#!/usr/bin/env node

'use strict';

const crypto = require('crypto');
const https  = require('https');
const zlib   = require('zlib');
const curve  = require('./vendor/curve25519.js');

const REGISTRATION_PUBLIC_KEY =
  Buffer.from('8e8c0f74c3ebc5d7a6865c6c3c843856b06121cce8ea774d22fb6f122512302d', 'hex');
const SIGNAL_KEY_TYPE  = 5;
const RELEASE_CHANNEL  = 0;
const WA_VERSION       = process.env.WA_VERSION || '2.26.45.71';

const DEVICE = {
  os: 'ios',
  model: 'iPhone 15 Pro',
  manufacturer: 'Apple',
  osVersion: '17.4.1',
  osBuildNumber: '21E236',
  modelId: 'iPhone16,1',
};

function prefixPubKey(raw32) {
  return Buffer.concat([Buffer.from([0x05]), Buffer.from(raw32)]);
}
function stripKeyPrefix(buf) {
  if (buf.length === 33 && buf[0] === 0x05) return buf.slice(1);
  return buf;
}
function intToBytes(n, len) {
  const buf = Buffer.alloc(len);
  for (let i = len - 1; i >= 0; i--) { buf[i] = n & 0xff; n = Math.floor(n / 256); }
  return buf;
}
function toUrlHex(buf) {
  return Array.from(buf).map(b => '%' + b.toString(16).toUpperCase().padStart(2, '0')).join('');
}
function toBase64Url(buf) {
  return Buffer.from(buf).toString('base64').replace(/\+/g, '-').replace(/\//g, '_');
}
function toBase64UrlNoPad(buf) {
  return toBase64Url(buf).replace(/=+$/, '');
}
function uuidv4() {
  return crypto.randomUUID();
}

function buildForm(pairs) {
  const parts = [];
  for (let i = 0; i < pairs.length; i += 2) {
    if (pairs[i + 1] == null) continue;
    parts.push(pairs[i] + '=' + pairs[i + 1]);
  }
  return parts.join('&');
}

const THREE_DIGIT_CCS = new Set([
  '211','212','213','216','218','220','221','222','223','224','225','226',
  '227','228','229','230','231','232','233','234','235','236','237','238',
  '239','240','241','242','243','244','245','246','247','248','249','250',
  '251','252','253','254','255','256','257','258','260','261','262','263',
  '264','265','266','267','268','269','290','291','297','298','299','350',
  '351','352','353','354','355','356','357','358','359','370','371','372',
  '373','374','375','376','377','378','380','381','382','383','385','386',
  '387','389','420','421','423','500','501','502','503','504','505','506',
  '507','508','509','590','591','592','593','594','595','596','597','598',
  '599','670','672','673','674','675','676','677','678','679','680','681',
  '682','683','685','686','687','688','689','690','691','692','850','852',
  '853','855','856','880','886','960','961','962','963','964','965','966',
  '967','968','970','971','972','973','974','975','976','977','992','993',
  '994','995','996','998'
]);
const TWO_DIGIT_CCS = new Set([
  '20','27','30','31','32','33','34','36','39','40','41','43','44','45',
  '46','47','48','49','51','52','53','54','55','56','57','58','60','61',
  '62','63','64','65','66','81','82','84','86','90','91','92','93','94',
  '95','98'
]);
function parsePhone(phoneNumber) {
  const str = String(phoneNumber).replace(/\D/g, '');
  const cc3 = str.slice(0, 3);
  if (THREE_DIGIT_CCS.has(cc3)) return { cc: cc3, national: String(BigInt(str.slice(3) || '0')) };
  const cc2 = str.slice(0, 2);
  if (TWO_DIGIT_CCS.has(cc2))   return { cc: cc2, national: String(BigInt(str.slice(2) || '0')) };
  return { cc: str.slice(0, 1), national: String(BigInt(str.slice(1) || '0')) };
}

const COUNTRY_META = {
  '90': { mcc: '286', mnc: '001', lg: 'tr', lc: 'TR' },
  '63': { mcc: '515', mnc: '001', lg: 'tl', lc: 'PH' },
  '1':  { mcc: '310', mnc: '001', lg: 'en', lc: 'US' },
  '49': { mcc: '262', mnc: '001', lg: 'de', lc: 'DE' },
  '44': { mcc: '235', mnc: '001', lg: 'en', lc: 'GB' },
  '40': { mcc: '226', mnc: '001', lg: 'ro', lc: 'RO' },
  '31': { mcc: '204', mnc: '001', lg: 'nl', lc: 'NL' },
  '33': { mcc: '208', mnc: '001', lg: 'fr', lc: 'FR' },
  '34': { mcc: '214', mnc: '001', lg: 'es', lc: 'ES' },
  '39': { mcc: '222', mnc: '001', lg: 'it', lc: 'IT' },
  '7':  { mcc: '250', mnc: '001', lg: 'ru', lc: 'RU' },
  '55': { mcc: '724', mnc: '001', lg: 'pt', lc: 'BR' },
  '52': { mcc: '334', mnc: '001', lg: 'es', lc: 'MX' },
  '62': { mcc: '510', mnc: '001', lg: 'id', lc: 'ID' },
  '91': { mcc: '404', mnc: '001', lg: 'hi', lc: 'IN' },
  '92': { mcc: '410', mnc: '001', lg: 'ur', lc: 'PK' },
  '20': { mcc: '602', mnc: '001', lg: 'ar', lc: 'EG' },
  '966': { mcc: '420', mnc: '001', lg: 'ar', lc: 'SA' },
  '971': { mcc: '424', mnc: '001', lg: 'ar', lc: 'AE' },
};

function makeStore(phoneDigits) {
  const noiseKp     = curve.generateKeyPair(crypto.randomBytes(32));
  const identityKp  = curve.generateKeyPair(crypto.randomBytes(32));
  const skeyKp      = curve.generateKeyPair(crypto.randomBytes(32));
  const signedPreKeyId = (crypto.randomBytes(3).readUIntBE(0, 3) & 0xffffff) || 1;

  const signature   = Buffer.from(curve.sign(Buffer.from(identityKp.private),
                                             prefixPubKey(skeyKp.public)));
  const registrationId = (crypto.randomBytes(2).readUInt16BE(0) & 0x3fff) + 1;
  return {
    phoneNumber: String(phoneDigits).replace(/^\+/, ''),
    noiseKeyPair:    noiseKp,
    identityKeyPair: identityKp,
    signedPreKey: {
      id: signedPreKeyId,
      public: prefixPubKey(skeyKp.public),
      private: skeyKp.private,
      signature,
    },
    registrationId,
    fdid: uuidv4(),
    deviceId: Buffer.from(uuidv4().replace(/-/g, ''), 'hex'),
    identityId: crypto.randomBytes(16),
    accessSessionId: toBase64UrlNoPad(crypto.randomBytes(16)),
  };
}

function buildPayload(store) {
  const { cc, national } = parsePhone(store.phoneNumber);
  const meta = COUNTRY_META[cc] || { lg: 'en', lc: 'US' };

  const fdid = store.fdid.toUpperCase();
  return buildForm([
    'cc',                cc,
    'in',                national,
    'rc',                String(RELEASE_CHANNEL),
    'lg',                meta.lg,
    'lc',                meta.lc,
    'authkey',           toBase64UrlNoPad(stripKeyPrefix(Buffer.from(store.noiseKeyPair.public))),
    'e_regid',           toBase64UrlNoPad(intToBytes(store.registrationId, 4)),
    'e_keytype',         toBase64UrlNoPad(Buffer.from([SIGNAL_KEY_TYPE])),
    'e_ident',           toBase64UrlNoPad(stripKeyPrefix(Buffer.from(store.identityKeyPair.public))),
    'e_skey_id',         toBase64UrlNoPad(intToBytes(store.signedPreKey.id, 3)),
    'e_skey_val',        toBase64UrlNoPad(stripKeyPrefix(Buffer.from(store.signedPreKey.public))),
    'e_skey_sig',        toBase64UrlNoPad(Buffer.from(store.signedPreKey.signature)),
    'fdid',              fdid,
    'expid',             toBase64UrlNoPad(store.deviceId),
    'id',                toUrlHex(store.identityId),
    'access_session_id', store.accessSessionId,
  ]);
}

function encryptPayload(plaintext) {
  const ephKp = curve.generateKeyPair(crypto.randomBytes(32));
  const ephemeralPub = Buffer.from(ephKp.public);
  const sharedKey    = Buffer.from(curve.sharedKey(
    Buffer.from(ephKp.private), REGISTRATION_PUBLIC_KEY));
  const iv = Buffer.alloc(12);
  const cipher = crypto.createCipheriv('aes-256-gcm', sharedKey, iv);
  const enc = Buffer.concat([cipher.update(plaintext, 'utf8'), cipher.final()]);
  const tag = cipher.getAuthTag();
  return toBase64Url(Buffer.concat([ephemeralPub, enc, tag]));
}

function httpPost(path, body) {
  const bodyBuf = Buffer.from(body, 'utf8');
  const headers = {
    'User-Agent':      `WhatsApp/${WA_VERSION} iOS/${DEVICE.osVersion} Device/${DEVICE.model}`,
    'WaMsysRequest':   '1',
    'request_token':   uuidv4().toUpperCase(),
    'Content-Type':    'application/x-www-form-urlencoded',
    'Connection':      'Keep-Alive',
    'Accept-Encoding': 'gzip',
    'Content-Length':  bodyBuf.length,
  };
  return new Promise((resolve, reject) => {
    const req = https.request({
      hostname: 'v.whatsapp.net',
      port: 443,
      path,
      method: 'POST',
      timeout: 20000,
      headers,
    }, (res) => {
      const chunks = [];
      res.on('data', d => chunks.push(d));
      res.on('end', () => {
        let buf = Buffer.concat(chunks);
        const encoding = String(res.headers['content-encoding'] || '');
        if (/gzip/i.test(encoding)) {
          try { buf = zlib.gunzipSync(buf); } catch (_) {  }
        }
        const text = buf.toString('utf8');
        resolve({ http: res.statusCode, text });
      });
    });
    req.on('error', reject);
    req.on('timeout', () => req.destroy(new Error('https timeout')));
    req.write(bodyBuf);
    req.end();
  });
}

function graphQLBanStatus(appealToken) {

  const payload =
    '{"variables":' + JSON.stringify(JSON.stringify({
      app_id: 'dev.app.id',
      request_token: appealToken,
    })) +
    ',"access_token":"WA|1015890928915437|3201f239340c1c8ec6262a6dad04200e"' +
    ',"doc_id":27883644401256929' +
    ',"lang":"tr-TR"' +

    ',"Content-Type":"application/json"}';
  const bodyBuf = Buffer.from(payload, 'utf8');
  const headers = {
    'User-Agent':     `WhatsApp/${WA_VERSION} iOS/${DEVICE.osVersion} Device/${DEVICE.model}`,
    'Content-Type':   'application/json',
    'Accept-Encoding': 'gzip',
    'Content-Length': bodyBuf.length,
    'Connection':     'Keep-Alive',
  };
  return new Promise((resolve) => {
    const req = https.request({
      hostname: 'graph.whatsapp.com',
      port: 443,
      path: '/graphql',
      method: 'POST',
      timeout: 20000,
      headers,
    }, (res) => {
      const chunks = [];
      res.on('data', d => chunks.push(d));
      res.on('end', () => {
        let buf = Buffer.concat(chunks);
        if (/gzip/i.test(String(res.headers['content-encoding'] || ''))) {
          try { buf = zlib.gunzipSync(buf); } catch (_) {  }
        }
        resolve({ http: res.statusCode, text: buf.toString('utf8') });
      });
    });
    req.on('error', e => resolve({ http: 0, text: '', error: String(e.message || e) }));
    req.on('timeout', () => req.destroy(new Error('graphql timeout')));
    req.write(bodyBuf);
    req.end();
  });
}

function parseGraphQLBanStatus(text) {
  try {
    const j = JSON.parse(text);
    const s = j && j.data && j.data.whatsapp_support_ban_appeal_status;
    if (!s || typeof s !== 'object') return { parse_ok: false, raw: text.slice(0, 500) };
    return {
      parse_ok: true,
      status:            s.status || null,
      reason:            s.reason || null,
      reason_url:        s.reason_url || null,
      ban_time:          typeof s.ban_time === 'number' ? s.ban_time : (s.ban_time ? Number(s.ban_time) : null),
      appeal_creation_time: typeof s.appeal_creation_time === 'number' ? s.appeal_creation_time : (s.appeal_creation_time ? Number(s.appeal_creation_time) : null),
      should_show_warning: typeof s.should_show_warning === 'boolean' ? s.should_show_warning : null,
      source:            'graph.whatsapp.com/graphql doc_id=27883644401256929 (sunucu, canlı)',
    };
  } catch (_) {
    return { parse_ok: false, raw: text.slice(0, 500) };
  }
}

const fs = require('fs');
const path = require('path');
const LOG_DIR = path.join(__dirname, '..', 'storage', 'logs');
const LOG_FILE = path.join(LOG_DIR, 'whatsapp.log');

function pad(n, w = 2) { return String(n).padStart(w, '0'); }
function apkTimestamp() {
  const d = new Date();
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ` +
         `${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}.${pad(d.getMilliseconds(), 3)}`;
}
function apkLog(level, msg) {
  try {
    fs.mkdirSync(LOG_DIR, { recursive: true });

    fs.appendFileSync(LOG_FILE, `${apkTimestamp()} ${level}/ [2:main] ${msg}\n`);
  } catch (_) {  }
}

function apkLogRegistration(digits, reason, data) {

  apkLog('I', `checker/number +${digits}`);
  apkLog('I', 'register-phone');
  if (reason === 'blocked') {
    apkLog('W', 'registrationutils/dialog/ban cancelable=true');
    const vt = data && data.violation_type !== undefined ? data.violation_type : null;
    const vp = data && data.violated_policy ? data.violated_policy : null;
    if (vt !== null) apkLog('I', `violation_type=${vt}`);
    if (vp) apkLog('I', `violated_policy=${vp}`);
    if (data && data.appeal_token) apkLog('I', 'appeal_token present');
  } else if (reason === null && (!data || data.status === 'ok')) {
    apkLog('I', 'registered');
  } else {

    apkLog('W', `registration/response/error ${reason || 'unknown'}`);
  }
  apkLog('I', `reg/${reason || (data && data.status) || 'unknown'} number=+${digits}`);
}

async function main() {
  const arg = process.argv[2];
  if (!arg || !/\d{7,15}/.test(String(arg).replace(/\D/g, ''))) {
    console.error(JSON.stringify({ error: 'bad_usage', hint: 'node engine.js <cc+numara>' }));
    process.exit(2);
  }
  const digits = String(arg).replace(/\D/g, '');
  const store = makeStore(digits);
  const plaintext = buildPayload(store);
  const enc = encryptPayload(plaintext);
  const body = 'ENC=' + enc;

  let http, text;
  try {
    ({ http, text } = await httpPost('/v2/exist', body));
  } catch (e) {
    apkLog('E', 'reg/cant-connect');
    apkLog('E', `registrationutils/dialog/cant-connect cancelable=false number=+${digits}`);
    console.error(JSON.stringify({ error: 'network', detail: String(e.message || e) }));
    process.exit(3);
  }

  let data;
  try { data = JSON.parse(text); }
  catch (_) { data = null; }

  const reason = data && data.reason !== undefined ? data.reason : (data && data.status === 'ok' ? null : null);
  apkLogRegistration(digits, reason, data);

  const out = {
    engine: 'waengine/1.0',
    number: '+' + digits,
    digits,
    http,
    wa_response: data !== null ? data : { raw: text.slice(0, 2000) },
  };

  const appealToken = data && data.appeal_token ? String(data.appeal_token) : null;
  if (appealToken) {
    out.ban_appeal_status = await graphQLBanStatus(appealToken).then(r => parseGraphQLBanStatus(r.text));
  }
  console.log(JSON.stringify(out, null, 2));
}

main().catch(e => {
  console.error(JSON.stringify({ error: 'fatal', detail: String(e && e.stack || e) }));
  process.exit(1);
});
