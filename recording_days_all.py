#!/usr/bin/env python3
"""Recording days for every camera of every NVR/DVR in the live_streams table.

  NVR -> Hikvision ISAPI   (logic of hik_recording_days.py)
  DVR -> CP Plus / Dahua   (logic of nvr_recording_days 1.py)

The result is printed and saved in camera_details:
  rec_from = oldest recording, rec_to = now, rec_days = days since oldest recording,
  rec_status = ok | no_recording | error, rec_error, rec_checked_at

Usage:
  python recording_days_all.py                 all NVR + DVR
  python recording_days_all.py --nvr 238       one live_streams.id (repeatable: --nvr 1 --nvr 2)
  python recording_days_all.py --type NVR      only Hikvision NVRs (or DVR)
  python recording_days_all.py --workers 10    devices checked in parallel (default 8)
  python recording_days_all.py --no-save       print only, do not write to DB
"""
import argparse
import os
import re
import uuid
import xml.etree.ElementTree as ET
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import date, datetime

import pymysql
import requests
from requests.auth import HTTPDigestAuth

ROOT = os.path.dirname(os.path.abspath(__file__))


# ───────────────────────── DB ─────────────────────────

def read_env():
    env = {}
    with open(os.path.join(ROOT, ".env"), encoding="utf-8") as f:
        for line in f:
            line = line.strip()
            if line and not line.startswith("#") and "=" in line:
                k, v = line.split("=", 1)
                env[k.strip()] = v.strip().strip('"').strip("'")
    return env


def db_connect():
    env = read_env()
    return pymysql.connect(
        host=env.get("DB_HOST", "127.0.0.1"), port=int(env.get("DB_PORT", 3306)),
        user=env.get("DB_USERNAME", "root"), password=env.get("DB_PASSWORD", ""),
        database=env["DB_DATABASE"], charset="utf8mb4", autocommit=True,
        cursorclass=pymysql.cursors.DictCursor,
    )


def load_devices(conn, ids, nvr_type):
    sql = ("SELECT id, ro_name, wh_name, nvr_dvr, static_ip, port, http_port, username, password, channel "
           "FROM live_streams WHERE UPPER(nvr_dvr) IN ('NVR','DVR') AND static_ip <> ''")
    args = []
    if ids:
        sql += " AND id IN (" + ",".join(["%s"] * len(ids)) + ")"
        args += ids
    if nvr_type:
        sql += " AND UPPER(nvr_dvr) = %s"
        args.append(nvr_type.upper())
    with conn.cursor() as cur:
        cur.execute(sql + " ORDER BY ro_name, wh_name, id", args)
        return cur.fetchall()


def save(conn, device_id, cam):
    now = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    data = {
        "rec_from": cam["start"],
        "rec_to": now if cam["start"] else None,
        "rec_days": cam["days"],
        "rec_status": cam["status"],
        "rec_error": (cam["error"] or None) and cam["error"][:250],
        "rec_checked_at": now,
        "updated_at": now,
    }
    sets = ", ".join(f"{k}=%s" for k in data)
    with conn.cursor() as cur:
        n = cur.execute(f"UPDATE camera_details SET {sets} WHERE live_stream_id=%s AND channel_no=%s",
                        [*data.values(), device_id, cam["channel"]])
        if n == 0:
            cur.execute("SELECT 1 FROM camera_details WHERE live_stream_id=%s AND channel_no=%s",
                        [device_id, cam["channel"]])
            if not cur.fetchone():  # camera not in camera_details yet
                row = {"live_stream_id": device_id, "channel_no": cam["channel"],
                       "camera_name": cam["name"], "device_ip": cam["ip"] or None,
                       "created_at": now, **data}
                cur.execute(f"INSERT INTO camera_details ({', '.join(row)}) VALUES ({', '.join(['%s'] * len(row))})",
                            list(row.values()))


# ───────────────────────── Hikvision (NVR) ─────────────────────────

class Hikvision:
    def __init__(self, base, user, password):
        self.base = base
        self.s = requests.Session()
        self.s.auth = HTTPDigestAuth(user, password)

    def isapi(self, method, path, body=None):
        r = self.s.request(method, f"{self.base}/ISAPI/{path}", data=body, timeout=60)
        r.raise_for_status()
        root = ET.fromstring(r.content)
        for el in root.iter():  # drop XML namespaces
            el.tag = el.tag.split("}")[-1]
        return root

    def cameras(self):
        for cam in self.isapi("GET", "ContentMgmt/InputProxy/channels").findall("InputProxyChannel"):
            channel = int(cam.findtext("id"))
            ip = cam.findtext("sourceInputPortDescriptor/ipAddress") or ""
            if ip in ("", "0.0.0.0", "192.168.0.0"):  # no camera added
                continue
            yield channel, cam.findtext("name") or f"Channel{channel}", ip

    def oldest_record(self, channel):
        body = f"""<?xml version="1.0" encoding="utf-8"?>
<CMSearchDescription>
  <searchID>{uuid.uuid4()}</searchID>
  <trackIDList><trackID>{channel * 100 + 1}</trackID></trackIDList>
  <timeSpanList><timeSpan>
    <startTime>2000-01-01T00:00:00Z</startTime>
    <endTime>{datetime.now():%Y-%m-%dT%H:%M:%S}Z</endTime>
  </timeSpan></timeSpanList>
  <maxResults>1</maxResults>
  <searchResultPostion>0</searchResultPostion>
  <metadataList><metadataDescriptor>//recordType.meta.std-cgi.com</metadataDescriptor></metadataList>
</CMSearchDescription>"""  # "Postion" spelling is Hikvision's
        start = self.isapi("POST", "ContentMgmt/search", body).findtext(".//searchMatchItem/timeSpan/startTime")
        return start.replace("T", " ")[:19] if start else None


# ───────────────────────── CP Plus / Dahua (DVR) ─────────────────────────

class Dahua:
    def __init__(self, base, user, password, channel_count):
        self.base = base
        self.channel_count = channel_count
        self.s = requests.Session()
        self.s.auth = HTTPDigestAuth(user, password)

    def cgi(self, path):
        r = self.s.get(f"{self.base}/cgi-bin/{path}", timeout=30)
        r.raise_for_status()
        return r.text

    def cameras(self):
        titles = re.findall(r"ChannelTitle\[(\d+)\]\.Name=([^\r\n]*)",
                            self.cgi("configManager.cgi?action=getConfig&name=ChannelTitle"))
        try:
            ips = {int(i): ip for i, ip in re.findall(
                r"NETCAMERA_INFO_(\d+)\.Address=([^\r\n]*)",
                self.cgi("configManager.cgi?action=getConfig&name=RemoteDevice"))}
        except requests.RequestException:
            ips = {}
        if not titles:  # fall back to channel count from DB
            titles = [(str(i), f"Channel {i + 1}") for i in range(self.channel_count)]
        for index, name in titles:
            ip = ips.get(int(index), "")
            if ips and ip in ("", "192.168.0.0"):  # no camera added
                continue
            yield int(index) + 1, name, ip

    def oldest_record(self, channel):
        obj = re.search(r"result=(\d+)", self.cgi("mediaFileFind.cgi?action=factory.create")).group(1)
        try:
            now = datetime.now().strftime("%Y-%m-%d%%20%H:%M:%S")
            try:
                self.cgi(f"mediaFileFind.cgi?action=findFile&object={obj}"
                         f"&condition.Channel={channel}"
                         f"&condition.StartTime=2000-01-01%2000:00:00"
                         f"&condition.EndTime={now}")
            except requests.HTTPError as e:
                if e.response.status_code == 400:  # some firmware: no files found
                    return None
                raise
            m = re.search(r"items\[0\]\.StartTime=([\d-]+ [\d:]+)",
                          self.cgi(f"mediaFileFind.cgi?action=findNextFile&object={obj}&count=1"))
            return m.group(1) if m else None
        finally:
            for action in ("close", "destroy"):
                try:
                    self.cgi(f"mediaFileFind.cgi?action={action}&object={obj}")
                except requests.RequestException:
                    pass


# ───────────────────────── Run ─────────────────────────

def web_port(dev):
    """http_port, else RTSP port 10xx -> web port 80xx (1080 -> 8080), else 80."""
    if dev["http_port"]:
        return dev["http_port"]
    m = re.fullmatch(r"10(\d\d)", str(dev["port"] or ""))
    return f"80{m.group(1)}" if m else "80"


def check_device(dev):
    """Return (device, cameras, error). Runs in a worker thread."""
    base = f"http://{dev['static_ip']}:{web_port(dev)}"
    if dev["nvr_dvr"].upper() == "NVR":
        client = Hikvision(base, dev["username"], dev["password"])
    else:
        client = Dahua(base, dev["username"], dev["password"], int(dev["channel"] or 0))

    try:
        cam_list = list(client.cameras())
    except Exception as e:  # device unreachable / wrong login
        return dev, [], f"{type(e).__name__}: {e}"

    cams = []
    for channel, name, ip in cam_list:
        cam = {"channel": channel, "name": name, "ip": ip, "start": None, "days": 0,
               "status": "no_recording", "error": None}
        try:
            start = client.oldest_record(channel)
            if start:
                cam.update(start=start, status="ok",
                           days=(date.today() - date.fromisoformat(start[:10])).days + 1)
        except Exception as e:
            cam.update(status="error", error=f"{type(e).__name__}: {e}")
        cams.append(cam)
    return dev, cams, None


def main():
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("--nvr", type=int, action="append", help="live_streams.id (repeatable)")
    ap.add_argument("--type", choices=["NVR", "DVR", "nvr", "dvr"])
    ap.add_argument("--workers", type=int, default=8)
    ap.add_argument("--no-save", action="store_true")
    args = ap.parse_args()

    conn = db_connect()
    devices = load_devices(conn, args.nvr, args.type)
    print(f"Checking {len(devices)} device(s) with {args.workers} workers...\n")

    ok = failed = 0
    with ThreadPoolExecutor(max_workers=args.workers) as pool:
        futures = [pool.submit(check_device, d) for d in devices]
        for fut in as_completed(futures):
            dev, cams, err = fut.result()
            head = (f"[{dev['id']}] {dev['ro_name']} / {dev['wh_name']}  "
                    f"{dev['nvr_dvr']}  {dev['static_ip']}:{web_port(dev)}")
            if err:
                failed += 1
                print(f"[FAIL] {head}\n    ERROR {err}\n")
                continue
            ok += 1
            print(f"[OK] {head}")
            print(f"    {'CH':<4}{'IP':<17}{'Camera':<32}{'Oldest recording':<22}Days")
            for c in cams:
                label = {"ok": c["start"], "no_recording": "No recording", "error": "ERROR"}[c["status"]]
                days = c["days"] if c["status"] != "error" else "-"
                print(f"    {c['channel']:<4}{c['ip'] or '-':<17}{c['name'][:31]:<32}{label:<22}{days}")
                if not args.no_save:
                    save(conn, dev["id"], c)
            print()

    print(f"Done: {ok} device(s) OK, {failed} unreachable." + ("" if args.no_save else " Saved to camera_details."))


if __name__ == "__main__":
    main()
