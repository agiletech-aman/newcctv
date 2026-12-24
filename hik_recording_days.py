#!/usr/bin/env python3
"""Show number of days of recording for every IP camera added on a Hikvision NVR."""
import os
import uuid
import xml.etree.ElementTree as ET
from datetime import date, datetime
from getpass import getpass

import requests
from requests.auth import HTTPDigestAuth

BASE = os.getenv("NVR_URL", "http://117.247.232.14:8081").rstrip("/")
USER = os.getenv("NVR_USER", "admin")

session = requests.Session()


def isapi(method, path, body=None):
    r = session.request(method, f"{BASE}/ISAPI/{path}", data=body, timeout=60)
    r.raise_for_status()
    root = ET.fromstring(r.content)
    for el in root.iter():  # drop XML namespaces
        el.tag = el.tag.split("}")[-1]
    return root


def oldest_record(channel):
    """Return start time of oldest recording on the channel main stream, or None."""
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
    root = isapi("POST", "ContentMgmt/search", body)
    start = root.findtext(".//searchMatchItem/timeSpan/startTime")
    return start.replace("T", " ").rstrip("Z") if start else None


def main():
    session.auth = HTTPDigestAuth(USER, os.getenv("NVR_PASS") or getpass("NVR password: "))
    channels = isapi("GET", "ContentMgmt/InputProxy/channels")

    print(f"{'CH':<4}{'IP':<17}{'Camera':<32}{'Oldest recording':<22}Days")
    for cam in channels.findall("InputProxyChannel"):
        channel = int(cam.findtext("id"))
        name = cam.findtext("name") or f"Channel{channel}"
        ip = cam.findtext("sourceInputPortDescriptor/ipAddress") or ""
        if ip in ("", "0.0.0.0", "192.168.0.0"):  # no camera added
            continue
        row = f"{channel:<4}{ip:<17}{name:<32}"
        try:
            start = oldest_record(channel)
        except (requests.RequestException, ET.ParseError):
            print(f"{row}{'ERROR':<22}-")
            continue
        days = (date.today() - date.fromisoformat(start[:10])).days + 1 if start else 0
        print(f"{row}{start or 'No recording':<22}{days}")


if __name__ == "__main__":
    main()
