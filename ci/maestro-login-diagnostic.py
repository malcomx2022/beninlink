#!/usr/bin/env python3
"""Classe uniquement le message login-erreur ; aucune donnée UI exportée."""
import json
import os
from pathlib import Path
import sys
import xml.etree.ElementTree as ET

APPS = {"mobile": "app.beninlink.marchand", "mobile-livreur": "app.beninlink.livreur"}
MAX_BYTES = 2 * 1024 * 1024


def classify(app, source):
    try:
        if source.stat().st_size > MAX_BYTES:
            return "UI_UNREADABLE"
        xml = source.read_bytes().decode("utf-8")
        if "<!DOCTYPE" in xml.upper() or "<!ENTITY" in xml.upper():
            return "UI_UNREADABLE"
        root = ET.fromstring(xml)
        if root.tag != "hierarchy":
            return "UI_UNREADABLE"
    except (OSError, ValueError, ET.ParseError):
        return "UI_UNREADABLE"
    targets = [node for node in root.iter("node")
               if node.get("resource-id") in ("login-erreur", APPS[app] + ":id/login-erreur")
               and node.get("package") == APPS[app]]
    if not targets:
        return "NO_LOGIN_ERROR_VISIBLE"
    if len(targets) != 1:
        return "AMBIGUOUS_LOGIN_ERROR"
    # Le livreur pose le testID sur un View ; son texte est dans un enfant.
    text = " ".join(node.get("text", "") for node in targets[0].iter("node"))
    text = " ".join(text.replace("’", "'").split())
    if text in ("Clé d'API invalide.", "Invalid API key."):
        return "API_KEY_REJECTED"
    if text in ("Les informations d'identification ne correspondent pas", "Credentials not match"):
        # Ce refus englobe aussi rôle/statut ; il ne révèle pas un compte.
        return "CREDENTIALS_REJECTED"
    if text.startswith(("Trop de tentatives de connexion.", "Too many login attempts.")):
        return "RATE_LIMITED"
    if text in ("Connexion au serveur impossible.", "La requête a expiré. Vérifiez votre connexion."):
        return "NETWORK_ERROR"
    if text.startswith("Réponse inattendue du serveur (HTTP ") or text.startswith("Erreur serveur (HTTP "):
        return "HTTP_ERROR"
    if text == "Une erreur inattendue est survenue.":
        return "UNEXPECTED_APP_ERROR"
    return "OTHER_LOGIN_ERROR"


def main():
    if len(sys.argv) != 4 or sys.argv[1] not in APPS:
        print("Diagnostic de connexion : arguments invalides.", file=sys.stderr)
        return 2
    app, source, destination = sys.argv[1:]
    report = {"schemaVersion": 1, "app": app, "code": classify(app, Path(source))}
    try:
        # Rapport neuf et privé ; jamais de texte, identifiant, URL ou mot de passe.
        with os.fdopen(os.open(destination, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600), "w") as f:
            json.dump(report, f, ensure_ascii=True)
            f.write("\n")
    except OSError:
        print("Diagnostic de connexion indisponible.", file=sys.stderr)
        return 2
    print("Diagnostic de connexion : " + report["code"])
    return 0


if __name__ == "__main__":
    sys.exit(main())
