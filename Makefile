run:
	./bin/cake startup
	./bin/cake seeds run DevelopmentData --yes --force
	npm run build
	./bin/cake server

clean:
	rm -f ~/.local/share/RhinoSpotter/upload_data.json
	rm data/*.sqlite
